<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\AuthorizationInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Plugin\ProtectProductImport;
use PHPUnit\Framework\TestCase;

/**
 * Import validation for field-level product ACL: allowed, denied and mixed files.
 */
class ProtectProductImportTest extends TestCase
{
    private const MAP = [
        'Nebula_Roles::product_price' => ['price', 'special_price', 'cost'],
        'Nebula_Roles::product_inventory' => ['qty', 'is_in_stock'],
    ];

    /** sku => stored default scope values. */
    private const STORED = [
        'A' => ['id' => 1, 'price' => '9.9900', 'special_price' => null, 'cost' => '4.0000', 'qty' => 10.0, 'is_in_stock' => 1],
        'B' => ['id' => 2, 'price' => '5.0000', 'special_price' => null, 'cost' => '2.0000', 'qty' => 0.0, 'is_in_stock' => 0],
    ];

    /** @var array<int, array{string, ?string, ?string}> */
    private array $errors = [];

    /**
     * @param array<int, string> $deniedResources
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, bool> row number => validation result after the plugin
     */
    private function validate(array $deniedResources, array $rows, string $behavior = 'append'): array
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => !in_array($resource, $deniedResources, true)
        );

        $resource = $this->createMock(ProductResource::class);
        $resource->method('getIdBySku')->willReturnCallback(
            static fn (string $sku): int|false => self::STORED[$sku]['id'] ?? false
        );
        $resource->method('getAttributeRawValue')->willReturnCallback(
            static function (int $id, array $codes): array {
                $row = current(array_filter(self::STORED, static fn (array $r): bool => $r['id'] === $id));
                return array_intersect_key($row, array_flip($codes));
            }
        );

        $stock = $this->createMock(StockRegistryInterface::class);
        $stock->method('getStockItemBySku')->willReturnCallback(function (string $sku): StockItemInterface {
            $item = $this->createMock(StockItemInterface::class);
            $item->method('getQty')->willReturn(self::STORED[$sku]['qty'] ?? 0.0);
            $item->method('getIsInStock')->willReturn(self::STORED[$sku]['is_in_stock'] ?? 0);
            return $item;
        });

        $subject = $this->createMock(ImportProduct::class);
        $subject->method('getBehavior')->willReturn($behavior);
        $subject->method('addRowError')->willReturnCallback(
            function (string $code, int $row, ?string $col = null, ?string $message = null) use ($subject) {
                $this->errors[$row] = [$code, $col, $message];
                return $subject;
            }
        );

        $plugin = new ProtectProductImport(new FieldAclGuard($authorization, self::MAP), $resource, $stock);

        $results = [];
        foreach ($rows as $number => $row) {
            $results[$number] = $plugin->afterValidateRow($subject, true, $row, $number);
        }

        return $results;
    }

    public function testFullAccessAdminChangesAnything(): void
    {
        $result = $this->validate([], [
            ['sku' => 'A', 'price' => '1.00', 'qty' => '99'],
            ['sku' => 'NEW', 'price' => '3.00'],
        ]);

        $this->assertSame([true, true], $result);
        $this->assertSame([], $this->errors);
    }

    public function testRowThatLeavesProtectedFieldsAloneIsAllowed(): void
    {
        $result = $this->validate(
            ['Nebula_Roles::product_price', 'Nebula_Roles::product_inventory'],
            [
                ['sku' => 'A', 'name' => 'New name'],
                ['sku' => 'A', 'name' => 'x', 'price' => '', 'qty' => ''],
                ['sku' => 'A', 'price' => '9.99', 'cost' => '4', 'qty' => '10.0000', 'is_in_stock' => '1'],
            ]
        );

        $this->assertSame([true, true, true], $result);
    }

    public function testChangedPriceIsRefusedWithAPerRowError(): void
    {
        $result = $this->validate(['Nebula_Roles::product_price'], [['sku' => 'A', 'price' => '12.50']]);

        $this->assertSame([false], $result);
        $this->assertSame('price', $this->errors[0][1]);
        $this->assertStringContainsString('price', (string) $this->errors[0][2]);
    }

    public function testNewProductWithProtectedValueIsRefusedButNameOnlyIsAllowed(): void
    {
        $result = $this->validate(['Nebula_Roles::product_price'], [
            ['sku' => 'NEW1', 'price' => '3.00'],
            ['sku' => 'NEW2', 'name' => 'Just a name'],
        ]);

        $this->assertSame([false, true], $result);
    }

    public function testProtectedValueInAdditionalAttributesIsCaught(): void
    {
        $result = $this->validate(['Nebula_Roles::product_price'], [
            ['sku' => 'A', 'additional_attributes' => 'color=red,special_price=5'],
            ['sku' => 'A', 'additional_attributes' => 'color=red'],
        ]);

        $this->assertSame([false, true], $result);
        $this->assertSame('special_price', $this->errors[0][1]);
    }

    public function testAdditionalAttributesOverrideABlankColumnAndCodesAreCaseInsensitive(): void
    {
        $result = $this->validate(['Nebula_Roles::product_price'], [
            ['sku' => 'A', 'special_price' => '', 'additional_attributes' => 'special_price=1'],
            ['sku' => 'A', 'additional_attributes' => 'Special_Price=1'],
            ['sku' => 'A', 'price' => '9.99', 'additional_attributes' => 'price=20'],
            ['sku' => 'A', 'price' => '20', 'additional_attributes' => 'price=9.99'],
        ]);

        $this->assertSame([false, false, false, true], $result);
    }

    public function testReplaceTreatsBlankOrAbsentProtectedColumnAsAWipe(): void
    {
        $denied = ['Nebula_Roles::product_price'];
        $result = $this->validate($denied, [
            ['sku' => 'A', 'name' => 'no price column'],
            ['sku' => 'A', 'price' => ''],
            ['sku' => 'A', 'price' => '9.99', 'cost' => '4'],
            ['sku' => 'NEW', 'name' => 'new product'],
        ], 'replace');

        $this->assertSame([false, false, true, true], $result);
    }

    public function testReplaceLeavesAnEmptyStoredValueEmpty(): void
    {
        $result = $this->validate(['Nebula_Roles::product_price'], [
            ['sku' => 'A', 'price' => '9.99', 'cost' => '4.00', 'special_price' => ''],
        ], 'replace');

        $this->assertSame([true], $result);
    }

    public function testMixedFileFailsOnlyTheDeniedRowsAndNamesEachOne(): void
    {
        $result = $this->validate(['Nebula_Roles::product_inventory'], [
            ['sku' => 'A', 'qty' => '10', 'price' => '99.00'],
            ['sku' => 'A', 'qty' => '11'],
            ['sku' => 'B', 'name' => 'ok'],
            ['sku' => 'B', 'is_in_stock' => '1'],
        ]);

        $this->assertSame([true, false, true, false], $result);
        $this->assertSame([1, 3], array_keys($this->errors));
    }

    public function testRowAlreadyRejectedByCoreIsLeftAlone(): void
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $subject = $this->createMock(ImportProduct::class);
        $subject->expects($this->never())->method('addRowError');

        $plugin = new ProtectProductImport(
            new FieldAclGuard($authorization, self::MAP),
            $this->createMock(ProductResource::class),
            $this->createMock(StockRegistryInterface::class)
        );

        $this->assertFalse($plugin->afterValidateRow($subject, false, ['sku' => 'A', 'price' => '1'], 0));
    }
}
