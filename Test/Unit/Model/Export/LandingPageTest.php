<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\Export;

use Magento\Eav\Model\Entity\Attribute;
use Magento\Eav\Model\Entity\AttributeFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Collection as DataCollection;
use Magento\Framework\Data\Collection\EntityFactoryInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Filter\TranslitUrl;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\ImportExport\Model\Export\Adapter\AbstractAdapter;
use Magento\ImportExport\Model\Export\Factory;
use Magento\ImportExport\Model\Export;
use Magento\ImportExport\Model\ResourceModel\CollectionByPagesIteratorFactory;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\Csv\ColumnProviderInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\CampaignTime;
use Nebula\LandingPage\Model\Csv\PageRow;
use Nebula\LandingPage\Model\Csv\StoreCodes;
use Nebula\LandingPage\Model\Export\LandingPage as ExportEntity;
use Nebula\LandingPage\Model\LandingPage;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\Collection;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;
use Nebula\LandingPage\Model\UrlKey;
use PHPUnit\Framework\TestCase;

class LandingPageTest extends TestCase
{
    private function provider(): ColumnProviderInterface
    {
        return new class implements ColumnProviderInterface {
            public function columns(): array
            {
                return ['pro_sort'];
            }

            public function errors(array $row, array $storeIdByCode, bool $isNew): array
            {
                return [];
            }

            public function toPost(array $row, array $storeIdByCode, ?LandingPageInterface $existing): array
            {
                return [];
            }

            public function fromPage(LandingPageInterface $page): array
            {
                return ['pro_sort' => '5'];
            }
        };
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function entity(array $parameters = []): ExportEntity
    {
        $attributes = $this->createMock(AttributeFactory::class);
        $attributes->method('create')->willReturnCallback(static fn (): Attribute => new class extends Attribute {
            public function __construct()
            {
            }

            public function getId()
            {
                return $this->getData('attribute_id');
            }
        });

        $select = $this->createMock(Select::class);
        $select->method('reset')->willReturnSelf();
        $select->method('columns')->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('fetchPairs')->willReturn([]);
        $select->method('getConnection')->willReturn($connection);
        $pages = $this->createMock(Collection::class);
        $pages->method('getSelect')->willReturn($select);
        $pageFactory = $this->createMock(CollectionFactory::class);
        $pageFactory->method('create')->willReturn($pages);

        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn('Europe/Amsterdam');
        $campaignTime = new CampaignTime($timezone);

        $storeCodes = $this->createMock(StoreCodes::class);
        $storeCodes->method('codeById')->willReturn([1 => 'default']);

        $entity = new ExportEntity(
            $this->createMock(ScopeConfigInterface::class),
            $this->createMock(StoreManagerInterface::class),
            $this->createMock(Factory::class),
            $this->createMock(CollectionByPagesIteratorFactory::class),
            $attributes,
            $pageFactory,
            new PageRow(
                new UrlKey(new TranslitUrl($this->createMock(ScopeConfigInterface::class))),
                $campaignTime,
                ['pro' => $this->provider()]
            ),
            $storeCodes,
            $campaignTime,
            ['attribute_collection' => new DataCollection($this->createMock(EntityFactoryInterface::class))]
        );

        return $entity->setParameters($parameters);
    }

    private function page(): LandingPage
    {
        return new class (
            $this->createMock(Context::class),
            $this->createMock(Registry::class)
        ) extends LandingPage {
            protected function _construct(): void
            {
            }
        };
    }

    public function testProviderColumnIsOfferedOnTheExportScreen(): void
    {
        $codes = array_map(
            static fn (Attribute $attribute): string => $attribute->getAttributeCode(),
            $this->entity()->getAttributeCollection()->getItems()
        );

        self::assertContains('pro_sort', $codes);
        self::assertContains('title', $codes);
    }

    public function testProviderColumnIsExportedWhenChosenAndDroppedWhenSkipped(): void
    {
        $page = $this->page();
        $page->setUrlKey('sale')->setTitle('Sale')->setStoreIds([1]);

        $rows = [];
        $writer = $this->createMock(AbstractAdapter::class);
        $writer->method('writeRow')->willReturnCallback(
            function (array $row) use (&$rows, $writer): AbstractAdapter {
                $rows[] = $row;

                return $writer;
            }
        );

        $chosen = $this->entity()->setWriter($writer);
        $chosen->exportItem($page);

        self::assertSame('5', $rows[0]['pro_sort']);

        $rows = [];
        $skipped = $this->entity([Export::FILTER_ELEMENT_SKIP => [$this->attributeId($this->entity(), 'pro_sort')]])
            ->setWriter($writer);
        $skipped->exportItem($page);

        self::assertArrayNotHasKey('pro_sort', $rows[0]);
        self::assertArrayHasKey('url_key', $rows[0]);
    }

    private function attributeId(ExportEntity $entity, string $code): int
    {
        foreach ($entity->getAttributeCollection() as $attribute) {
            if ($attribute->getAttributeCode() === $code) {
                return (int) $attribute->getAttributeId();
            }
        }

        self::fail('Attribute ' . $code . ' is not offered.');
    }
}
