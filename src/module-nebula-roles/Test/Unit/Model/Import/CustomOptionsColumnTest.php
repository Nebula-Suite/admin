<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model\Import;

use Nebula\Roles\Model\Import\CustomOptionsColumn;
use PHPUnit\Framework\Attributes\DataProvider;

final class CustomOptionsColumnTest extends ImportColumnTestCase
{
    private const ENGRAVING = 'name=Engraving,type=field,required=0';
    private const SIZE = 'name=Size,type=drop_down,required=0';
    private const SAME = self::ENGRAVING . ',price=3,price_type=fixed|'
        . self::SIZE . ',price=1,price_type=fixed,option_title=S|'
        . self::SIZE . ',price=2,price_type=percent,option_title=M';

    protected function setUp(): void
    {
        $this->tables = [
            'catalog_product_option' => [1 => 'field', 2 => 'drop_down'],
            'catalog_product_option_title' => [
                ['id' => 1, 'store_id' => 0, 'title' => 'Engraving'],
                ['id' => 2, 'store_id' => 0, 'title' => 'Size'],
            ],
            'catalog_product_option_price' => [
                ['id' => 1, 'store_id' => 0, 'price' => '3.0000', 'price_type' => 'fixed'],
            ],
            'catalog_product_option_type_value' => [11 => 2, 12 => 2],
            'catalog_product_option_type_title' => [
                ['id' => 11, 'store_id' => 0, 'title' => 'S'],
                ['id' => 12, 'store_id' => 0, 'title' => 'M'],
            ],
            'catalog_product_option_type_price' => [
                ['id' => 11, 'store_id' => 0, 'price' => '1.0000', 'price_type' => 'fixed'],
                ['id' => 12, 'store_id' => 0, 'price' => '2.0000', 'price_type' => 'percent'],
            ],
        ];
    }

    #[DataProvider('cells')]
    public function testACellIsComparedWithTheStoredOptions(string $cell, bool $changes): void
    {
        $this->assertSame($changes, $this->changes(['custom_options' => $cell]));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function cells(): array
    {
        return [
            'everything as stored' => [self::SAME, false],
            'amounts left out' => [self::ENGRAVING . '|' . self::SIZE . ',option_title=S', false],
            'other amount' => [self::ENGRAVING . ',price=1,price_type=fixed', true],
            'other amount type' => [self::ENGRAVING . ',price=3,price_type=percent', true],
            'amount set to zero' => [self::ENGRAVING . ',price=0', true],
            'other amount of a value' => [self::SIZE . ',price=9,price_type=fixed,option_title=S', true],
            'other amount type of a value' => [self::SIZE . ',price=2,price_type=fixed,option_title=M', true],
            'new option without a price' => ['name=Gift,type=field', false],
            'new option with a zero price' => ['name=Gift,type=field,price=0', false],
            'new option with a price' => ['name=Gift,type=field,price=4', true],
            'known title with another type' => ['name=Engraving,type=area,price=3,price_type=fixed', true],
            'new value without a price' => [self::SIZE . ',option_title=XL', false],
            'new value with a price' => [self::SIZE . ',price=4,option_title=XL', true],
            'value line without an option' => ['name=Size,type=,price=1,option_title=S', true],
            'blank cell removes the options' => ['', true],
            'empty value constant removes the options' => ['__EMPTY__VALUE__', true],
        ];
    }

    public function testARowWithoutTheColumnChangesNothing(): void
    {
        $this->assertFalse($this->changes(['name' => 'x']));
        $this->assertFalse($this->changes(['_custom_option_price' => '1']));
    }

    public function testABlankCellIsFineWhenNoOptionHasAPrice(): void
    {
        $this->tables['catalog_product_option_price'] = [];
        $this->tables['catalog_product_option_type_price'] = [];

        $this->assertFalse($this->changes(['custom_options' => '']));
    }

    public function testAnOldPriceColumnBesideTheCellIsRefused(): void
    {
        $this->assertTrue($this->changes(['custom_options' => self::ENGRAVING, '_custom_option_price' => '1']));
    }

    public function testANewProductMayOnlyHaveOptionsWithoutAPrice(): void
    {
        $this->assertFalse($this->changes(['custom_options' => self::ENGRAVING], null));
        $this->assertTrue($this->changes(['custom_options' => self::ENGRAVING . ',price=3'], null));
    }

    public function testEveryStoredOptionWithTheTitleHasToHoldTheAmount(): void
    {
        $this->tables['catalog_product_option'][3] = 'field';
        $this->tables['catalog_product_option_title'][] = ['id' => 3, 'store_id' => 0, 'title' => 'Engraving'];
        $this->tables['catalog_product_option_price'][] =
            ['id' => 3, 'store_id' => 0, 'price' => '4.0000', 'price_type' => 'fixed'];
        $row = ['custom_options' => self::ENGRAVING . ',price=3,price_type=fixed'];

        $this->assertTrue($this->changes($row));

        $this->tables['catalog_product_option_price'][1]['price'] = '3.0000';

        $this->assertFalse($this->changes($row));
    }

    public function testAStoreViewRowIsReadTogetherWithTheRowBeforeIt(): void
    {
        $default = ['sku' => 'A', 'custom_options' => self::SAME];
        $store = $default + ['store_view_code' => 'default'];
        $otherAmount = ['custom_options' => str_replace('price=2', 'price=7', self::SAME)] + $store;

        $this->assertSame([false, false], $this->changesPerRow([$default, $store]));
        $this->assertSame([false, true], $this->changesPerRow([$default, $otherAmount]));
    }

    public function testAStoreViewRowOnItsOwnAddsAPrice(): void
    {
        $default = ['sku' => 'A', 'custom_options' => self::SAME];
        $store = $default + ['store_view_code' => 'default'];

        $this->assertSame([true], $this->changesPerRow([$store]));
        $this->assertSame([false, false, true], $this->changesPerRow([$default, ['sku' => 'A', 'name' => 'x'], $store]));
        $this->assertSame([false, false, true], $this->changesPerRow([$default, ['sku' => 'B'], $store]));
    }

    public function testTwoRowsOfOneProductMayNotStandForDifferentOptions(): void
    {
        $this->assertSame([false, true], $this->changesPerRow([
            ['sku' => 'A', 'custom_options' => self::ENGRAVING],
            ['sku' => 'A', 'custom_options' => self::SIZE . ',option_title=S'],
        ]));
    }

    public function testAnAmountPerStoreViewCountsOnlyWhenPricesAreNotGlobal(): void
    {
        $this->tables['catalog_product_option_price'][] =
            ['id' => 1, 'store_id' => 1, 'price' => '5.0000', 'price_type' => 'fixed'];
        $rows = [
            ['sku' => 'A', 'custom_options' => self::ENGRAVING . ',price=3'],
            ['sku' => 'A', 'store_view_code' => 'default', 'custom_options' => self::ENGRAVING . ',price=5'],
        ];

        $this->assertSame([false, false], $this->changesPerRow($rows, false));
        $this->assertSame([false, true], $this->changesPerRow($rows));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function changes(array $row, ?int $linkId = 9): bool
    {
        return (new CustomOptionsColumn($this->database(), $this->catalogData(), $this->storeManager()))
            ->changesPrice($this->import(), $row + ['sku' => 'A'], $linkId);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, bool>
     */
    private function changesPerRow(array $rows, bool $isPriceGlobal = true): array
    {
        $column = new CustomOptionsColumn($this->database(), $this->catalogData($isPriceGlobal), $this->storeManager());
        $import = $this->import();

        return array_map(static fn (array $row): bool => $column->changesPrice($import, $row, 9), $rows);
    }
}
