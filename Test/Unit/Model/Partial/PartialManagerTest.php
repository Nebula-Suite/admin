<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Partial;

use Magento\Config\Model\ResourceModel\Config\Data\Collection as ConfigDataCollection;
use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory as ConfigDataCollectionFactory;
use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Email\Model\Template;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\EmailTemplateEditor\Model\Partial\PartialManager;

class PartialManagerTest extends TestCase
{
    private TemplateFactory&MockObject $templateFactory;
    private TemplateResource&MockObject $templateResource;
    private ScopeConfigInterface&MockObject $scopeConfig;
    private WriterInterface&MockObject $configWriter;
    private ConfigDataCollectionFactory&MockObject $configDataCollectionFactory;
    private ConfigDataCollection&MockObject $configDataCollection;
    private PartialManager $manager;

    protected function setUp(): void
    {
        $this->templateFactory = $this->createMock(TemplateFactory::class);
        $this->templateResource = $this->createMock(TemplateResource::class);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->configWriter = $this->createMock(WriterInterface::class);
        $this->configDataCollectionFactory = $this->createMock(ConfigDataCollectionFactory::class);
        $this->configDataCollection = $this->createMock(ConfigDataCollection::class);

        $this->configDataCollectionFactory->method('create')->willReturn($this->configDataCollection);
        $this->configDataCollection->method('addFieldToFilter')->willReturnSelf();
        $this->configDataCollection->method('setPageSize')->willReturnSelf();

        $this->manager = new PartialManager(
            $this->templateFactory,
            $this->templateResource,
            $this->scopeConfig,
            $this->configWriter,
            $this->configDataCollectionFactory
        );
    }

    /** Stub the EXACT-scope override lookup (core_config_data row) to a value, or null when unset. */
    private function stubExactOverride(?string $value): void
    {
        $this->configDataCollection->method('getFirstItem')
            ->willReturn(new DataObject($value === null ? [] : ['value' => $value]));
    }

    /** A Template mock whose magic getters return the given per-row codes. */
    private function templateWithCodes(int $id, string $code, string $origCode): Template&MockObject
    {
        $template = $this->createMock(Template::class);
        $template->method('getId')->willReturn($id);
        // getTemplateCode()/getOrigTemplateCode() are magic accessors resolved through
        // DataObject::__call(), the real method createMock() can intercept.
        $template->method('__call')->willReturnCallback(
            static fn (string $method) => match ($method) {
                'getTemplateCode' => $code,
                'getOrigTemplateCode' => $origCode,
                default => null,
            }
        );

        return $template;
    }

    public function testSaveCreatesAnOwnedRowAtStoreScopeWhenNothingIsOwnedThere(): void
    {
        $this->stubExactOverride(null);

        $template = $this->createMock(Template::class);
        $currentId = 0;
        // A plain closure (not `fn`) so `use (&$currentId)` captures by reference.
        $template->method('getId')->willReturnCallback(function () use (&$currentId) {
            return $currentId;
        });
        $this->templateFactory->method('create')->willReturn($template);

        $this->templateResource->expects(self::once())
            ->method('save')
            ->with($template)
            ->willReturnCallback(function ($tpl) use (&$currentId) {
                $currentId = 42;
                return $tpl;
            });

        $this->configWriter->expects(self::once())
            ->method('save')
            ->with('design/email/header_template', '42', ScopeInterface::SCOPE_STORES, 5);

        self::assertSame(42, $this->manager->save('header', 5, '<p>hi</p>', 'body{}'));
    }

    public function testSaveCreatesAnOwnedRowAtDefaultScopeWhenStoreIdIsZero(): void
    {
        $this->stubExactOverride(null);

        $template = $this->createMock(Template::class);
        $currentId = 0;
        $template->method('getId')->willReturnCallback(function () use (&$currentId) {
            return $currentId;
        });
        $this->templateFactory->method('create')->willReturn($template);

        $this->templateResource->method('save')->willReturnCallback(function ($tpl) use (&$currentId) {
            $currentId = 7;
            return $tpl;
        });

        $this->configWriter->expects(self::once())
            ->method('save')
            ->with('design/email/footer_template', '7', ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0);

        self::assertSame(7, $this->manager->save('footer', 0, '<p>bye</p>', ''));
    }

    public function testSaveReusesTheRowItAlreadyOwnsAtThisScope(): void
    {
        $this->stubExactOverride('99');

        // The exact-scope pointer targets our own per-store row → reuse it.
        $template = $this->templateWithCodes(99, 'design_email_header_template_store_3', 'design_email_header_template');
        $template->expects(self::once())->method('load')->with(99);
        $this->templateFactory->method('create')->willReturn($template);

        $this->templateResource->method('save')->willReturn($template);
        $this->configWriter->expects(self::once())
            ->method('save')
            ->with('design/email/header_template', '99', ScopeInterface::SCOPE_STORES, 3);

        self::assertSame(99, $this->manager->save('header', 3, 'text', 'styles'));
    }

    public function testSaveNeverEditsAnInheritedOrMerchantRowInPlace(): void
    {
        // The exact-scope pointer targets a row we do NOT own (a merchant's own
        // template sharing the config path): a brand-new owned row must be created,
        // never that row edited in place.
        $this->stubExactOverride('500');

        $foreign = $this->templateWithCodes(500, 'merchant_custom_header', 'merchant_custom_header');
        $fresh = $this->createMock(Template::class);
        $freshId = 0;
        $fresh->method('getId')->willReturnCallback(function () use (&$freshId) {
            return $freshId;
        });
        // First create() returns the loaded foreign holder, second the fresh owned row.
        $this->templateFactory->method('create')->willReturnOnConsecutiveCalls($foreign, $fresh);

        // The foreign row must never be saved; only the fresh owned row is.
        $this->templateResource->expects(self::once())
            ->method('save')
            ->with($fresh)
            ->willReturnCallback(function ($tpl) use (&$freshId) {
                $freshId = 88;
                return $tpl;
            });
        $this->configWriter->expects(self::once())
            ->method('save')
            ->with('design/email/header_template', '88', ScopeInterface::SCOPE_STORES, 3);

        self::assertSame(88, $this->manager->save('header', 3, 'text', 'styles'));
    }

    /**
     * A row with our EXACT per-store code can exist while the config points
     * elsewhere (a Brand & chrome force-save, or a merchant repointing
     * design/email/*_template via System Configuration, leaves it unassigned).
     * save() must REUSE that row — creating a second row with the same code
     * fails core's checkCodeUsage() ("Duplicate Of Template Name") on every
     * retry, dead-locking Design-page saves for that store forever.
     */
    public function testSaveReusesAnUnassignedRowCarryingItsOwnPerStoreCode(): void
    {
        // The exact-scope pointer targets a foreign row (e.g. chrome's own
        // nebula_chrome_header_store3 after a force-save)…
        $this->stubExactOverride('500');
        $foreign = $this->templateWithCodes(500, 'nebula_chrome_header_store3', 'design_email_header_template');

        // …while OUR per-store row still exists, unassigned, under its code.
        // Exercise the real DataObject setters: older Magento versions implement these
        // through __call, while newer versions declare them on AbstractTemplate.
        $reusable = $this->getMockBuilder(Template::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId'])
            ->getMock();
        $reusable->method('getId')->willReturn(99);
        $reusable->setData('template_code', 'design_email_header_template_store_3');

        $this->templateFactory->method('create')->willReturnOnConsecutiveCalls($foreign, $reusable);
        $this->templateResource->expects(self::once())
            ->method('load')
            ->with($reusable, 'design_email_header_template_store_3', 'template_code');

        // The REUSED row is saved (never a fresh duplicate, never the foreign row)…
        $this->templateResource->expects(self::once())->method('save')->with($reusable);
        // …its identity is left alone (no setTemplateCode — the code already matches)…
        // …and the config is reassigned to it.
        $this->configWriter->expects(self::once())
            ->method('save')
            ->with('design/email/header_template', '99', ScopeInterface::SCOPE_STORES, 3);

        self::assertSame(99, $this->manager->save('header', 3, 'text', 'styles'));

        self::assertSame('design_email_header_template_store_3', $reusable->getData('template_code'));
        self::assertSame('design_email_header_template', $reusable->getData('orig_template_code'));
        self::assertSame('text', $reusable->getData('template_text'));
        self::assertSame('styles', $reusable->getData('template_styles'));
    }

    public function testSaveRejectsAnInvalidWhich(): void
    {
        $this->expectException(LocalizedException::class);
        $this->manager->save('sidebar', 1, 'text', 'styles');
    }

    public function testResetDeletesOnlyTheConfigPathWhenNothingIsOwned(): void
    {
        $this->stubExactOverride(null);

        $this->configWriter->expects(self::once())
            ->method('delete')
            ->with('design/email/header_template', ScopeInterface::SCOPE_STORES, 5);
        $this->templateResource->expects(self::never())->method('delete');

        $this->manager->reset('header', 5);
    }

    public function testResetDeletesTheConfigPathAtDefaultScope(): void
    {
        $this->stubExactOverride(null);

        $this->configWriter->expects(self::once())
            ->method('delete')
            ->with('design/email/footer_template', ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0);

        $this->manager->reset('footer', 0);
    }

    public function testResetAlsoDeletesTheOwnedRowAtThisScope(): void
    {
        $this->stubExactOverride('12');

        $template = $this->templateWithCodes(12, 'design_email_header_template_store_5', 'design_email_header_template');
        $template->method('load')->with(12);
        $this->templateFactory->method('create')->willReturn($template);

        $this->configWriter->expects(self::once())->method('delete');
        $this->templateResource->expects(self::once())->method('delete')->with($template);

        $this->manager->reset('header', 5);
    }

    public function testResetNeverDeletesAnInheritedOrMerchantRow(): void
    {
        // The pointer targets a row whose per-store code does not match ours (an
        // inherited default, or a merchant's own template) — must not be deleted.
        $this->stubExactOverride('12');

        $template = $this->templateWithCodes(12, 'design_email_header_template_store_0', 'design_email_header_template');
        $template->method('load')->with(12);
        $this->templateFactory->method('create')->willReturn($template);

        $this->templateResource->expects(self::never())->method('delete');

        $this->manager->reset('header', 5);
    }
}
