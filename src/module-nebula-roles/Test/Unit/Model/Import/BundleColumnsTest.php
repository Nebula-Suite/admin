<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model\Import;

use Nebula\Roles\Model\Import\BundleColumns;
use PHPUnit\Framework\Attributes\DataProvider;

final class BundleColumnsTest extends ImportColumnTestCase
{
    private const PICK = 'name=Pick,type=radio,required=0,sku=item-b';

    protected function setUp(): void
    {
        $this->tables = ['catalog_product_bundle_selection' => [
            ['selection_id' => '4', 'price' => '3.0000', 'type' => '0', 'sku' => 'item-b', 'title' => 'Pick'],
        ]];
    }

    #[DataProvider('cells')]
    public function testACellIsComparedWithTheStoredItems(string $cell, bool $changes): void
    {
        $this->assertSame($changes, $this->changes($cell));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function cells(): array
    {
        return [
            'as stored' => [self::PICK . ',price=3,price_type=fixed', false],
            'amount left out' => [self::PICK . ',price_type=fixed,default_qty=2', false],
            'price type left out becomes a percentage' => [self::PICK, true],
            'other amount' => [self::PICK . ',price=1,price_type=fixed', true],
            'other amount, semicolons' => [str_replace(',', ';', self::PICK) . ';price=1;price_type=fixed', true],
            'other amount on the second line' => [self::PICK . ',price_type=fixed|' . self::PICK . ',price=1,price_type=fixed', true],
            'new item without a price' => ['name=Free,type=radio,sku=item-b,price=0,price_type=fixed', false],
            'new item with a price' => ['name=Extra,type=radio,sku=item-a,price=2,price_type=fixed', true],
            'id of a stored item' => [self::PICK . ',price=3,price_type=fixed,selection_id=1', true],
            'blank cell' => ['', false],
        ];
    }

    public function testANewBundleMayOnlyHaveItemsWithoutAPrice(): void
    {
        $this->assertFalse($this->changes(self::PICK . ',price=0', null));
        $this->assertTrue($this->changes(self::PICK . ',price=3,price_type=fixed', null));
    }

    public function testACellThatCoreAlreadyTookApartIsCompared(): void
    {
        $item = ['name' => 'Pick', 'sku' => 'item-b', 'price_type' => 'fixed'];

        $this->assertFalse($this->changes([$item + ['price' => '3']]));
        $this->assertTrue($this->changes([$item + ['price' => '1']]));
    }

    public function testAWebsitePriceCountsOnlyWhenPricesAreNotGlobal(): void
    {
        $cell = self::PICK . ',price=3,price_type=fixed,price_website_base=';

        $this->assertFalse($this->changes($cell . '1'));
        $this->assertFalse($this->changes($cell . '3', isPriceGlobal: false));
        $this->assertTrue($this->changes($cell . '1', isPriceGlobal: false));

        $this->tables['catalog_product_bundle_selection_price'] =
            [['selection_id' => '4', 'website_id' => '1', 'price' => '1.0000', 'type' => '0']];

        $this->assertFalse($this->changes($cell . '1', isPriceGlobal: false));
        $this->assertTrue($this->changes($cell . '3', isPriceGlobal: false));
    }

    public function testThePriceTypeIsComparedUnderBothItsNames(): void
    {
        $columns = $this->columns();

        $this->assertFalse($columns->changesPriceType(['bundle_price_type' => 'fixed'], '1', false));
        $this->assertTrue($columns->changesPriceType(['bundle_price_type' => 'dynamic'], '1', false));
        $this->assertTrue($columns->changesPriceType(['bundle_price_type' => 'fixed', 'price_type' => 'dynamic'], '1', false));
        $this->assertFalse($columns->changesPriceType(['bundle_price_type' => ''], '1', false));
    }

    public function testReplaceMakesABundleWithoutAPriceTypeDynamic(): void
    {
        $this->assertTrue($this->columns()->changesPriceType([], '1', true));
        $this->assertFalse($this->columns()->changesPriceType([], '0', true));
    }

    private function changes(mixed $cell, ?int $linkId = 9, bool $isPriceGlobal = true): bool
    {
        return $this->columns($isPriceGlobal)->changesPrice($this->import(), ['bundle_values' => $cell], $linkId);
    }

    private function columns(bool $isPriceGlobal = true): BundleColumns
    {
        return new BundleColumns($this->database(), $this->catalogData($isPriceGlobal), $this->storeManager());
    }
}
