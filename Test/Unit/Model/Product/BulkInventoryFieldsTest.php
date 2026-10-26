<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product;

use Magento\CatalogInventory\Model\Source\Backorders;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Theme\Model\Product\BulkInventoryFields;
use PHPUnit\Framework\TestCase;

/**
 * The Advanced Inventory field list is read by the form and the save controller alike, so these tests pin both
 * what is offered and what a POST may write.
 */
final class BulkInventoryFieldsTest extends TestCase
{
    private function fields(bool $msi, bool $singleSource = true, bool $inventoryAllowed = true): BulkInventoryFields
    {
        $moduleManager = $this->createStub(ModuleManager::class);
        $moduleManager->method('isEnabled')->willReturn($msi);

        $singleSourceMode = $this->createStub(IsSingleSourceModeInterface::class);
        $singleSourceMode->method('execute')->willReturn($singleSource);
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturn($singleSourceMode);

        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(static fn (string $path): ?string => [
            'cataloginventory/item_options/min_qty' => '0',
            'cataloginventory/item_options/min_sale_qty' => '[{"customer_group_id":"32000","min_sale_qty":"2"}]',
            'cataloginventory/item_options/max_sale_qty' => '10000',
        ][$path] ?? null);

        $backorders = $this->createStub(Backorders::class);
        $backorders->method('toOptionArray')->willReturn([
            ['value' => 0, 'label' => 'No Backorders'],
            ['value' => 1, 'label' => 'Allow Qty Below 0'],
        ]);

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($inventoryAllowed);
        $aclGuard = new FieldAclGuard(
            $authorization,
            ['Nebula_Roles::product_inventory' => ['qty' => 'qty', 'is_in_stock' => 'is_in_stock']]
        );

        return new BulkInventoryFields($moduleManager, $objectManager, $config, $backorders, $aclGuard);
    }

    public function testSingleSourceOffersCoresElevenFieldsInCoresOrder(): void
    {
        self::assertSame(
            ['manage_stock', 'qty', 'min_qty', 'min_sale_qty', 'max_sale_qty', 'is_qty_decimal', 'backorders',
                'notify_stock_qty', 'enable_qty_increments', 'qty_increments', 'is_in_stock'],
            array_keys($this->fields(true)->all())
        );
    }

    public function testMultiSourceHoldsBackTheThreeFieldsThatBelongToEachSource(): void
    {
        $offered = array_keys($this->fields(true, false)->all());

        self::assertNotContains('qty', $offered);
        self::assertNotContains('notify_stock_qty', $offered);
        self::assertNotContains('is_in_stock', $offered);
        self::assertCount(8, $offered);
    }

    public function testWithoutMsiEveryFieldIsOfferedWhateverTheSourceMode(): void
    {
        self::assertCount(11, $this->fields(false, false)->all());
    }

    public function testAPerGroupMinimumCartQtyShowsOneAsItsDefault(): void
    {
        self::assertSame('1', $this->fields(true)->all()['min_sale_qty']['configDefault']);
        self::assertSame('10000', $this->fields(true)->all()['max_sale_qty']['configDefault']);
    }

    public function testOnlyTickedFieldsAreWrittenWhateverElseIsPosted(): void
    {
        $data = $this->fields(true)->collect(
            ['qty' => '5', 'min_qty' => '2', 'is_in_stock' => '0'],
            ['qty' => '1']
        );

        self::assertSame(['qty' => 5.0], $data);
    }

    public function testUseConfigWritesOnlyTheFlagAndAValueClearsIt(): void
    {
        $fields = $this->fields(true);

        self::assertSame(
            ['use_config_min_qty' => 1],
            $fields->collect(['min_qty' => '7', 'use_config_min_qty' => '1'], ['min_qty' => '1'])
        );
        self::assertSame(
            ['min_qty' => 7.0, 'use_config_min_qty' => 0],
            $fields->collect(['min_qty' => '7'], ['min_qty' => '1'])
        );
        self::assertSame(
            ['enable_qty_increments' => 1, 'use_config_enable_qty_inc' => 0],
            $fields->collect(['enable_qty_increments' => '1'], ['enable_qty_increments' => '1'])
        );
    }

    public function testAFieldTheFormDoesNotOfferCannotBePosted(): void
    {
        self::assertSame([], $this->fields(true, false)->collect(['qty' => '5'], ['qty' => '1']));
        self::assertSame([], $this->fields(true)->collect(['stock_id' => '2'], ['stock_id' => '1']));
    }

    public function testATickedNumberMustBeANumber(): void
    {
        $this->expectException(LocalizedException::class);
        $this->fields(true)->collect(['qty' => 'lots'], ['qty' => '1']);
    }

    public function testATickedChoiceMustBeOneOfItsOptions(): void
    {
        $this->expectException(LocalizedException::class);
        $this->fields(true)->collect(['backorders' => '9'], ['backorders' => '1']);
    }

    public function testARoleWithoutInventoryAccessIsNotOfferedQtyOrStockAvailability(): void
    {
        $offered = array_keys($this->fields(false, true, false)->all());

        self::assertNotContains('qty', $offered);
        self::assertNotContains('is_in_stock', $offered);
        self::assertContains('min_qty', $offered);
    }

    public function testARoleWithoutInventoryAccessCannotPostQty(): void
    {
        $this->expectException(LocalizedException::class);
        $this->fields(false, true, false)->collect(['qty' => '0'], ['qty' => '1']);
    }

    public function testARoleWithoutInventoryAccessCannotPostStockAvailability(): void
    {
        $this->expectException(LocalizedException::class);
        $this->fields(true, true, false)->collect(['is_in_stock' => '0'], ['is_in_stock' => '1']);
    }

    public function testAnOverflowingNumberIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->fields(true)->collect(['qty' => '1e400'], ['qty' => '1']);
    }
}
