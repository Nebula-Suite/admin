<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\AuthorizationInterface;
use Magento\ImportExport\Model\Import;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\ActingUser;
use Nebula\Roles\Model\Import\PriceColumns;
use Nebula\Roles\Model\Import\StoredProduct;
use Nebula\Roles\Model\Import\StoredProductReader;
use Nebula\Roles\Model\Import\StoreViewValues;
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
        'P' => ['id' => 3, 'price' => '7.0000', 'special_price' => null, 'cost' => null, 'qty' => 3.0, 'is_in_stock' => 1],
        'B' => ['id' => 2, 'price' => '5.0000', 'special_price' => null, 'cost' => '2.0000', 'qty' => 0.0, 'is_in_stock' => 0],
    ];

    /** @var array<int, array{string, ?string, ?string}> */
    private array $errors = [];

    /** @var array<string, array<string, mixed>> */
    private array $stored = self::STORED;

    /** What core sets for the pass it is in, null outside one. */
    private ?string $passBehavior = null;

    /** What the check on prices that are no attributes finds. */
    private ?string $changedPriceColumn = null;

    private ?int $userId = 1;

    /**
     * @param array<int, string> $deniedResources
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, bool> row number => validation result after the plugin
     */
    private function validate(
        array $deniedResources,
        array $rows,
        string $behavior = 'append',
        string $separator = ',',
        bool $enclosed = false
    ): array {
        $subject = $this->subject($behavior, $separator, $enclosed);
        $plugin = $this->plugin($deniedResources);

        $results = [];
        foreach ($rows as $number => $row) {
            $results[$number] = $plugin->afterValidateRow($subject, true, $row + ['product_type' => 'simple'], $number);
        }

        return $results;
    }

    /**
     * @param array<int, string> $deniedResources
     */
    private function plugin(array $deniedResources): ProtectProductImport
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => !in_array($resource, $deniedResources, true)
        );

        $actingUser = $this->createStub(ActingUser::class);
        $actingUser->method('getUserId')->willReturnCallback(fn (): ?int => $this->userId);

        $reader = $this->createStub(StoredProductReader::class);
        $reader->method('read')->willReturnCallback(
            function (string $sku, array $codes, bool $withPriceRows): ?StoredProduct {
                $row = $this->stored[strtoupper($sku)] ?? null;

                return $row === null ? null : new StoredProduct(
                    $row['id'],
                    'simple',
                    array_intersect_key($row, array_flip($codes)),
                    array_intersect_key($row['stores'] ?? [], array_flip($codes)),
                    hasPriceRows: $withPriceRows && ($row['priceRows'] ?? false)
                );
            }
        );

        $storeViews = $this->createStub(StoreViewValues::class);
        $storeViews->method('writtenBy')->willReturnCallback(
            static fn (string $storeCode): array => $storeCode === '' ? [0] : [1, 2]
        );

        $priceColumns = $this->createStub(PriceColumns::class);
        $priceColumns->method('findChanged')->willReturnCallback(fn (): ?string => $this->changedPriceColumn);

        return new ProtectProductImport(
            new FieldAclGuard($authorization, self::MAP),
            $actingUser,
            $reader,
            $storeViews,
            $priceColumns
        );
    }

    /**
     * Core's own reading of additional_attributes is private, so it runs for real on this mock.
     */
    private function subject(string $behavior, string $separator = ',', bool $enclosed = false): ImportProduct
    {
        $attribute = $this->createMock(AbstractAttribute::class);
        $attribute->method('getFrontendInput')->willReturn('text');

        $subject = $this->createMock(ImportProduct::class);
        $subject->method('getMultipleValueSeparator')->willReturn($separator);
        $subject->method('retrieveAttributeByCode')->willReturn($attribute);
        (new \ReflectionProperty(ImportProduct::class, '_parameters'))
            ->setValue($subject, [Import::FIELDS_ENCLOSURE => $enclosed ? '1' : '0']);
        $subject->method('getBehavior')->willReturnCallback(fn (): string => $this->passBehavior ?? $behavior);
        $subject->method('addRowError')->willReturnCallback(
            function (string $code, int $row, ?string $col = null, ?string $message = null) use ($subject) {
                $this->errors[$row] = [$code, $col, $message];
                return $subject;
            }
        );

        return $subject;
    }

    /**
     * Runs an import as core's Replace does: every row is validated, the products are deleted, and every
     * row is validated again before it is written.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array{0: array<int, bool>, 1: array<int, bool>} results before and after the delete
     */
    private function replaceRun(ProtectProductImport $plugin, ImportProduct $subject, array $rows): array
    {
        $stored = $this->stored;
        $passes = [];
        $plugin->aroundImportData($subject, function () use ($plugin, $subject, $rows, &$passes): bool {
            foreach (['delete', 'append'] as $pass => $behavior) {
                $this->passBehavior = $behavior;
                foreach ($rows as $number => $row) {
                    $passes[$pass][$number] = $plugin->afterValidateRow($subject, true, $row, $number);
                }
                $this->stored = [];
            }

            return true;
        });
        $this->stored = $stored;
        $this->passBehavior = null;

        return $passes;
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

    public function testAdditionalAttributesAreReadWithEveryImportSetting(): void
    {
        $denied = ['Nebula_Roles::product_price', 'Nebula_Roles::product_inventory'];

        $result = $this->validate($denied, [
            ['sku' => 'A', 'additional_attributes' => 'name=x|price=9.99|qty=10'],
            ['sku' => 'A', 'additional_attributes' => 'name=x|price=20'],
        ], 'append', '|');
        $this->assertSame([true, false], $result);

        $result = $this->validate($denied, [
            ['sku' => 'A', 'additional_attributes' => 'name="x, y",price="9.99",cost="4",qty="10"'],
            ['sku' => 'A', 'additional_attributes' => 'name="x",price="20"'],
        ], 'append', ',', true);
        $this->assertSame([true, false], $result);
    }

    public function testARowThatCoreCannotReadIsRefused(): void
    {
        $result = $this->validate(['Nebula_Roles::product_price'], [
            ['sku' => 'A', 'product_type' => null, 'additional_attributes' => 'color=red'],
        ]);

        $this->assertSame([false], $result);
        $this->assertSame('additional_attributes', $this->errors[0][1]);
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

    public function testAPriceThatIsTheOnlyStoredValueCanBeRepeated(): void
    {
        $result = $this->validate(['Nebula_Roles::product_price'], [
            ['sku' => 'P', 'price' => '7'],
            ['sku' => 'P', 'price' => '8'],
        ]);

        $this->assertSame([true, false], $result);
    }

    public function testReplaceAcceptsTheSameRowsAfterTheProductsAreDeleted(): void
    {
        $rows = [
            ['sku' => 'A', 'price' => '9.99', 'cost' => '4', 'qty' => '10', 'is_in_stock' => '1'],
            ['sku' => 'a', 'store_view_code' => 'default', 'name' => 'Store name'],
            ['sku' => 'P', 'price' => '7', 'qty' => '3', 'is_in_stock' => '1'],
        ];

        foreach ([['Nebula_Roles::product_price'], ['Nebula_Roles::product_inventory'], []] as $denied) {
            $passes = $this->replaceRun($this->plugin($denied), $this->subject('replace'), $rows);

            $this->assertSame([[true, true, true], [true, true, true]], $passes);
        }

        $this->assertSame([], $this->errors);
    }

    public function testReplaceComparesARowReadAfterItsProductWasDeleted(): void
    {
        $plugin = $this->plugin(['Nebula_Roles::product_price']);
        $subject = $this->subject('replace');
        $results = [];

        $plugin->aroundImportData($subject, function () use ($plugin, $subject, &$results): void {
            $this->passBehavior = 'delete';
            $results[] = $plugin->afterValidateRow($subject, true, ['sku' => 'A', 'name' => 'First part', 'price' => '9.99'], 0);
            $this->stored = [];
            $results[] = $plugin->afterValidateRow($subject, true, ['sku' => 'a', 'price' => '9.99'], 1);
            $results[] = $plugin->afterValidateRow($subject, true, ['sku' => 'A', 'price' => '10'], 2);
        });

        $this->assertSame([true, true, false], $results);
    }

    public function testReplaceRefusesAChangedPriceBeforeAndAfterTheDelete(): void
    {
        $passes = $this->replaceRun(
            $this->plugin(['Nebula_Roles::product_price']),
            $this->subject('replace'),
            [['sku' => 'A', 'price' => '1', 'cost' => '4'], ['sku' => 'NEW', 'price' => '1']]
        );

        $this->assertSame([[false, false], [false, false]], $passes);
    }

    public function testASecondImportReadsTheStoredValuesAgain(): void
    {
        $plugin = $this->plugin(['Nebula_Roles::product_price']);
        $subject = $this->subject('replace');
        $rows = [['sku' => 'A', 'price' => '9.99', 'cost' => '4']];

        $this->assertSame([[true], [true]], $this->replaceRun($plugin, $subject, $rows));

        $this->stored['A']['price'] = '12.0000';

        $this->assertSame([[false], [false]], $this->replaceRun($plugin, $subject, $rows));
    }

    public function testAFailedImportLeavesNothingBehind(): void
    {
        $plugin = $this->plugin(['Nebula_Roles::product_price']);
        $subject = $this->subject('replace');
        $row = ['sku' => 'A', 'price' => '9.99', 'cost' => '4'];

        try {
            $plugin->aroundImportData($subject, function () use ($plugin, $subject, $row): void {
                $plugin->afterValidateRow($subject, true, $row, 0);
                throw new \RuntimeException('stopped');
            });
            $this->fail('The exception must reach the caller.');
        } catch (\RuntimeException $e) {
            $this->assertSame('stopped', $e->getMessage());
        }

        $this->stored['A']['price'] = '12.0000';

        $this->assertFalse($plugin->afterValidateRow($subject, true, $row, 0));
    }

    public function testRowAlreadyRejectedByCoreIsLeftAlone(): void
    {
        $subject = $this->createMock(ImportProduct::class);
        $subject->expects($this->never())->method('addRowError');

        $this->assertFalse(
            $this->plugin(['Nebula_Roles::product_price'])
                ->afterValidateRow($subject, false, ['sku' => 'A', 'price' => '1'], 0)
        );
    }

    public function testAStoreViewRowIsComparedWithEveryStoreViewItWrites(): void
    {
        $this->stored['A']['stores'] = ['price' => [1 => '8', 2 => '8']];
        $this->stored['B']['stores'] = ['price' => [1 => '8']];

        $result = $this->validate(['Nebula_Roles::product_price'], [
            ['sku' => 'A', 'store_view_code' => 'default', 'price' => '8'],
            ['sku' => 'A', 'store_view_code' => 'default', 'price' => '9.99'],
            ['sku' => 'A', 'price' => '8'],
            ['sku' => 'B', 'store_view_code' => 'default', 'price' => '8'],
        ]);

        $this->assertSame([true, false, false, false], $result);
    }

    public function testAChangedPriceThatIsNoAttributeIsRefusedForThePriceRightOnly(): void
    {
        $this->changedPriceColumn = 'custom_options';
        $row = [['sku' => 'A', 'custom_options' => 'name=Engraving,type=field,price=1']];

        $this->assertSame([true], $this->validate([], $row));
        $this->assertSame([true], $this->validate(['Nebula_Roles::product_inventory'], $row));
        $this->assertSame([], $this->errors);
        $this->assertSame([false], $this->validate(['Nebula_Roles::product_price'], $row));
        $this->assertSame('custom_options', $this->errors[0][1]);
    }

    public function testADeleteFileIsNotReadForPrices(): void
    {
        $this->changedPriceColumn = 'custom_options';

        $this->assertSame([true], $this->validate(['Nebula_Roles::product_price'], [['sku' => 'A']], 'delete'));
    }

    public function testReplaceRefusesAProductThatWouldLoseOptionTierItemOrLinkPrices(): void
    {
        $this->stored['A']['priceRows'] = true;
        $row = ['sku' => 'A', 'price' => '9.99', 'cost' => '4', 'qty' => '10', 'is_in_stock' => '1'];

        $this->assertSame(
            [[false], [false]],
            $this->replaceRun($this->plugin(['Nebula_Roles::product_price']), $this->subject('replace'), [$row])
        );
        $this->assertSame('sku', $this->errors[0][1]);
        $this->assertSame([false], $this->validate(['Nebula_Roles::product_price'], [$row], 'replace'));
        $this->assertSame([true], $this->validate(['Nebula_Roles::product_price'], [$row]));
        $this->assertSame([true], $this->validate(['Nebula_Roles::product_inventory'], [$row], 'replace'));
    }

    public function testReplaceRefusesAProductThatWouldLoseAStoreViewPrice(): void
    {
        $row = ['sku' => 'A', 'price' => '9.99', 'cost' => '4'];

        $this->stored['A']['stores'] = ['price' => [1 => '9.99']];
        $this->assertSame([true], $this->validate(['Nebula_Roles::product_price'], [$row], 'replace'));

        $this->stored['A']['stores'] = ['price' => [1 => '8']];
        $this->assertSame([false], $this->validate(['Nebula_Roles::product_price'], [$row], 'replace'));
    }

    public function testReplaceRefusesAPriceThatTheFileAdds(): void
    {
        $this->changedPriceColumn = 'custom_options';
        $row = ['sku' => 'A', 'price' => '9.99', 'cost' => '4', 'custom_options' => 'name=Gift,type=field,price=2'];

        $this->assertSame(
            [[false], [false]],
            $this->replaceRun($this->plugin(['Nebula_Roles::product_price']), $this->subject('replace'), [$row])
        );
    }

    public function testAnImportByAScriptIsNotChecked(): void
    {
        $this->userId = null;

        $this->assertSame([true], $this->validate(['Nebula_Roles::product_price'], [['sku' => 'A', 'price' => '1']]));
    }
}
