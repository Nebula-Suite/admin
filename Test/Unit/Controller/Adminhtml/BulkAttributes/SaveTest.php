<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\BulkAttributes;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Helper\Product\Edit\Action\Attribute as AttributeHelper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Filter\DateTime as DateTimeFilter;
use Magento\Catalog\Model\ProductFactory;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute as ProductAttribute;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\Backend\AbstractBackend;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Theme\Controller\Adminhtml\BulkAttributes\Save;
use Nebula\Theme\Model\Product\BulkAttributeSaver;
use Nebula\Theme\Model\Product\BulkInventoryFields;
use Nebula\Theme\Model\Product\BulkInventoryUpdater;
use Nebula\Theme\Model\Product\BulkOfferedAttributes;
use Nebula\Theme\Model\Product\BulkSelectionFingerprint;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Core's bulk screen turns simples virtual (and back) through the has-weight switch beside Weight:
 * `product_has_weight` reaches Product\Action::updateAttributes(), which runs the type transition.
 * It is not an EAV attribute, so it rides on the Weight row's toggle rather than one of its own.
 */
class SaveTest extends TestCase
{
    private BulkAttributeSaver&MockObject $saver;
    private ?ManagerInterface $messages = null;
    private ?HttpRequest $request = null;
    private ?BulkInventoryFields $inventoryFields = null;
    private ?BulkInventoryUpdater $inventoryUpdater = null;

    /** @var array<string, mixed> */
    private array $post = [];

    /** @var string[] */
    private array $offered = ['weight', 'name'];

    public function testATickedNoWeightReachesCoreAsTheTransition(): void
    {
        $this->post = [
            'toggle' => ['weight' => '1'],
            'attributes' => ['weight' => '', 'product_has_weight' => '0', 'name' => 'x'],
        ];

        $this->expectSaved(['weight' => '', 'product_has_weight' => '0']);

        $this->controller()->execute();
    }

    public function testATickedHasWeightReachesCoreWithTheWeight(): void
    {
        $this->post = [
            'toggle' => ['weight' => '1'],
            'attributes' => ['weight' => '2.5', 'product_has_weight' => '1'],
        ];

        $this->expectSaved(['weight' => '2.5', 'product_has_weight' => '1']);

        $this->controller()->execute();
    }

    /**
     * ConfigurableProduct's TypeTransitionManager plugin reads a non-empty `attributes` request param as the
     * configurable matrix and makes every transitioned product configurable. Core's form only escapes it
     * because its save always queues; a synchronous save here runs inside this request.
     */
    public function testTheTransitionDoesNotSeeThePostedAttributesAsAConfigurableMatrix(): void
    {
        $this->post = [
            'toggle' => ['weight' => '1'],
            'attributes' => ['weight' => '', 'product_has_weight' => '0'],
        ];

        $this->saver->expects($this->once())->method('save')
            ->willReturnCallback(function (): string {
                $this->assertEmpty($this->request?->getParam('attributes'));

                return BulkAttributeSaver::PATH_SYNC;
            });

        $this->controller()->execute();
    }

    public function testAnUntickedWeightRowSendsNoTransition(): void
    {
        $this->post = [
            'toggle' => ['name' => '1'],
            'attributes' => ['weight' => '', 'product_has_weight' => '0', 'name' => 'x'],
        ];

        $this->expectSaved(['name' => 'x']);

        $this->controller()->execute();
    }

    public function testATransitionCannotBeToggledOnItsOwn(): void
    {
        $this->post = [
            'toggle' => ['product_has_weight' => '1'],
            'attributes' => ['product_has_weight' => '0'],
        ];

        $this->saver->expects($this->never())->method('save');

        $this->controller()->execute();
    }

    /**
     * A selection holding a type Weight does not apply to (grouped) is offered no Weight row, as in core,
     * so there is no switch either.
     */
    public function testNoTransitionWhereWeightIsNotOffered(): void
    {
        $this->offered = ['name'];
        $this->post = [
            'toggle' => ['weight' => '1', 'name' => '1'],
            'attributes' => ['weight' => '', 'product_has_weight' => '0', 'name' => 'x'],
        ];

        $this->expectSaved(['name' => 'x']);

        $this->controller()->execute();
    }

    public function testAValueOtherThanYesOrNoIsRefused(): void
    {
        $this->post = [
            'toggle' => ['weight' => '1'],
            'attributes' => ['weight' => '1', 'product_has_weight' => 'simple'],
        ];

        $this->saver->expects($this->never())->method('save');
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects($this->once())->method('addErrorMessage');
        $this->messages = $messages;

        $this->controller()->execute();
    }

    public function testAnInventoryOnlySaveReportsTheInventoryNotTheAttributes(): void
    {
        $this->post = ['inventory' => ['qty' => '7'], 'toggle_inventory' => ['qty' => '1']];
        $this->givenInventoryAppliedNow();
        $this->saver->expects($this->never())->method('save');

        $this->assertSame(['The Advanced Inventory of 2 products has been updated.'], $this->successMessages());
    }

    public function testAnAttributeAndInventorySaveReportsBoth(): void
    {
        $this->post = [
            'toggle' => ['name' => '1'],
            'attributes' => ['name' => 'x'],
            'inventory' => ['qty' => '7'],
            'toggle_inventory' => ['qty' => '1'],
        ];
        $this->givenInventoryAppliedNow();
        $this->saver->expects($this->once())->method('save')->willReturn(BulkAttributeSaver::PATH_SYNC);

        $this->assertSame(
            ['The attributes and the Advanced Inventory of 2 products have been updated.'],
            $this->successMessages()
        );
    }

    public function testAnAttributeOnlySaveReportsTheAttributes(): void
    {
        $this->post = ['toggle' => ['name' => '1'], 'attributes' => ['name' => 'x']];
        $this->saver->expects($this->once())->method('save')->willReturn(BulkAttributeSaver::PATH_SYNC);

        $this->assertSame(['The attributes of 2 products have been updated.'], $this->successMessages());
    }

    public function testAWebsiteOnlySaveReportsTheWebsiteAssignmentNotTheAttributes(): void
    {
        $this->post = ['add_website_ids' => ['2'], 'remove_website_ids' => ['3']];
        $this->saver->expects($this->once())->method('save')
            ->with([4, 5], [], [2], [3], 0, 1)
            ->willReturn(BulkAttributeSaver::PATH_SYNC);

        $this->assertSame(['The website assignment of 2 products has been updated.'], $this->successMessages());
    }

    public function testAnAttributeAndWebsiteSaveReportsBoth(): void
    {
        $this->post = ['toggle' => ['name' => '1'], 'attributes' => ['name' => 'x'], 'remove_website_ids' => ['3']];
        $this->saver->expects($this->once())->method('save')->willReturn(BulkAttributeSaver::PATH_SYNC);

        $this->assertSame(
            ['The attributes and the website assignment of 2 products have been updated.'],
            $this->successMessages()
        );
    }

    public function testAWebsiteAndInventorySaveReportsBoth(): void
    {
        $this->post = [
            'add_website_ids' => ['2'],
            'inventory' => ['qty' => '7'],
            'toggle_inventory' => ['qty' => '1'],
        ];
        $this->givenInventoryAppliedNow();
        $this->saver->expects($this->once())->method('save')->willReturn(BulkAttributeSaver::PATH_SYNC);

        $this->assertSame(
            ['The website assignment and the Advanced Inventory of 2 products have been updated.'],
            $this->successMessages()
        );
    }

    public function testAnAttributeWebsiteAndInventorySaveReportsAllThree(): void
    {
        $this->post = [
            'toggle' => ['name' => '1'],
            'attributes' => ['name' => 'x'],
            'add_website_ids' => ['2'],
            'inventory' => ['qty' => '7'],
            'toggle_inventory' => ['qty' => '1'],
        ];
        $this->givenInventoryAppliedNow();
        $this->saver->expects($this->once())->method('save')->willReturn(BulkAttributeSaver::PATH_SYNC);

        $this->assertSame(
            ['The attributes, the website assignment and the Advanced Inventory of 2 products have been updated.'],
            $this->successMessages()
        );
    }

    public function testAFailedInventoryAfterAWebsiteOnlySaveNamesTheWebsiteAssignment(): void
    {
        $this->post = ['add_website_ids' => ['2'], 'inventory' => ['qty' => '7'], 'toggle_inventory' => ['qty' => '1']];

        $this->assertSame(
            ['The website assignment was saved, but the Advanced Inventory update failed: boom'],
            $this->inventoryFailureMessages()
        );
    }

    public function testAFailedInventoryAfterAnAttributeOnlySaveNamesTheAttributes(): void
    {
        $this->post = [
            'toggle' => ['name' => '1'],
            'attributes' => ['name' => 'x'],
            'inventory' => ['qty' => '7'],
            'toggle_inventory' => ['qty' => '1'],
        ];

        $this->assertSame(
            ['The attributes were saved, but the Advanced Inventory update failed: boom'],
            $this->inventoryFailureMessages()
        );
    }

    public function testAFailedInventoryAfterAnAttributeAndWebsiteSaveNamesBoth(): void
    {
        $this->post = [
            'toggle' => ['name' => '1'],
            'attributes' => ['name' => 'x'],
            'remove_website_ids' => ['2'],
            'inventory' => ['qty' => '7'],
            'toggle_inventory' => ['qty' => '1'],
        ];

        $this->assertSame(
            ['The attributes and the website assignment were saved, but the Advanced Inventory update failed: boom'],
            $this->inventoryFailureMessages()
        );
    }

    /**
     * Runs the posted save with an attribute part that succeeds and an inventory part that throws.
     *
     * @return array<int, string|null> the messages passed to addExceptionMessage
     */
    private function inventoryFailureMessages(): array
    {
        $fields = $this->createStub(BulkInventoryFields::class);
        $fields->method('collect')->willReturn(['qty' => 7.0]);
        $this->inventoryFields = $fields;
        $updater = $this->createStub(BulkInventoryUpdater::class);
        $updater->method('apply')->willThrowException(new \RuntimeException('boom'));
        $this->inventoryUpdater = $updater;
        $this->saver->method('pathFor')->willReturn(BulkAttributeSaver::PATH_SYNC);
        $this->saver->expects($this->once())->method('save')->willReturn(BulkAttributeSaver::PATH_SYNC);

        $failures = [];
        $messages = $this->createStub(ManagerInterface::class);
        $messages->method('addExceptionMessage')->willReturnCallback(
            function (\Throwable $e, ?string $message) use (&$failures, $messages): ManagerInterface {
                $failures[] = $message;

                return $messages;
            }
        );
        $this->messages = $messages;

        $this->controller()->execute();

        return $failures;
    }

    private function givenInventoryAppliedNow(): void
    {
        $fields = $this->createStub(BulkInventoryFields::class);
        $fields->method('collect')->willReturn(['qty' => 7.0]);
        $this->inventoryFields = $fields;

        $updater = $this->createStub(BulkInventoryUpdater::class);
        $updater->method('apply')->willReturn(true);
        $this->inventoryUpdater = $updater;

        $this->saver->method('pathFor')->willReturn(BulkAttributeSaver::PATH_SYNC);
    }

    /**
     * Runs the save and returns the success messages it added, rendered.
     *
     * @return string[]
     */
    private function successMessages(): array
    {
        $added = [];
        $messages = $this->createStub(ManagerInterface::class);
        $messages->method('addSuccessMessage')->willReturnCallback(
            function (mixed $message) use (&$added, $messages): ManagerInterface {
                $added[] = (string) $message;

                return $messages;
            }
        );
        $this->messages = $messages;

        $this->controller()->execute();

        return $added;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function expectSaved(array $attributes): void
    {
        $this->saver->expects($this->once())->method('save')
            ->with([4, 5], $attributes, [], [], 0, 1)
            ->willReturn(BulkAttributeSaver::PATH_SYNC);
    }

    protected function setUp(): void
    {
        $this->saver = $this->createMock(BulkAttributeSaver::class);
    }

    private function controller(): Save
    {
        $request = $this->createStub(HttpRequest::class);
        $request->method('getParam')->willReturnCallback(
            fn (string $key, mixed $default = null) => $this->post[$key] ?? $default
        );
        $request->method('setParam')->willReturnCallback(
            function (string $key, mixed $value) use ($request): HttpRequest {
                $this->post[$key] = $value;

                return $request;
            }
        );
        $this->request = $request;

        $redirect = $this->createStub(Redirect::class);
        $redirect->method('setPath')->willReturnSelf();
        $redirectFactory = $this->createStub(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($redirect);

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);
        $context->method('getMessageManager')->willReturn($this->messages ?? $this->createStub(ManagerInterface::class));
        $context->method('getResultRedirectFactory')->willReturn($redirectFactory);

        $helper = $this->createStub(AttributeHelper::class);
        $helper->method('getProductIds')->willReturn(['4', '5']);
        $helper->method('getSelectedStoreId')->willReturn(0);
        $helper->method('getStoreWebsiteId')->willReturn(1);

        $offered = [];
        foreach ($this->offered as $code) {
            $offered[$code] = $this->attribute($code);
        }
        $offeredAttributes = $this->createStub(BulkOfferedAttributes::class);
        $offeredAttributes->method('all')->willReturn($offered);

        $eavConfig = $this->createStub(EavConfig::class);
        $eavConfig->method('getAttribute')->willReturnCallback(fn (string $type, string $code) => $this->attribute($code));

        $productFactory = $this->createStub(ProductFactory::class);
        $productFactory->method('create')->willReturn($this->createStub(Product::class));

        $aclGuard = $this->createStub(FieldAclGuard::class);
        $aclGuard->method('isEditable')->willReturn(true);

        $fingerprint = $this->createStub(BulkSelectionFingerprint::class);
        $fingerprint->method('matches')->willReturn(true);

        return new Save(
            $context,
            $helper,
            $offeredAttributes,
            $this->saver,
            $eavConfig,
            $productFactory,
            $this->createStub(DateTimeFilter::class),
            $this->createStub(TimezoneInterface::class),
            $aclGuard,
            $this->inventoryFields ?? $this->createStub(BulkInventoryFields::class),
            $this->inventoryUpdater ?? $this->createStub(BulkInventoryUpdater::class),
            $fingerprint
        );
    }

    private function attribute(string $code): ProductAttribute
    {
        $backend = $this->createStub(AbstractBackend::class);
        $backend->method('validate')->willReturn(true);

        $attribute = $this->createStub(ProductAttribute::class);
        $attribute->method('getAttributeCode')->willReturn($code);
        $attribute->method('getFrontendInput')->willReturn($code === 'weight' ? 'weight' : 'text');
        $attribute->method('getBackendType')->willReturn($code === 'weight' ? 'decimal' : 'varchar');
        $attribute->method('getBackend')->willReturn($backend);

        return $attribute;
    }
}
