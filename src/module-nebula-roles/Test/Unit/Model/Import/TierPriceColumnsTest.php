<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model\Import;

use Nebula\Roles\Model\Import\TierPriceColumns;
use PHPUnit\Framework\Attributes\DataProvider;

final class TierPriceColumnsTest extends ImportColumnTestCase
{
    /**
     * @param array{0: string, 1: string, 2: string, 3: string} $cells website, group, quantity and price
     */
    #[DataProvider('rows')]
    public function testARowIsComparedWithTheStoredTierPrice(array $cells, bool $isPriceGlobal, bool $changes): void
    {
        $row = ['entity_id' => 9, 'website_id' => 0, 'all_groups' => 1, 'customer_group_id' => 0, 'qty' => 5.0];
        $this->tables['catalog_product_entity_tier_price'] = [
            $row + ['value' => '8.0000'],
            ['website_id' => 1, 'all_groups' => 0, 'customer_group_id' => 2, 'value' => '6.0000'] + $row,
        ];
        $columns = ['_tier_price_website', '_tier_price_customer_group', '_tier_price_qty', '_tier_price_price'];

        $this->assertSame($changes, $this->column($isPriceGlobal)->changesPrice(array_combine($columns, $cells), 9));
    }

    /**
     * @return array<string, array{0: array<int, string>, 1: bool, 2: bool}>
     */
    public static function rows(): array
    {
        return [
            'as stored' => [['all', 'all', '5', '8'], true, false],
            'other price' => [['all', 'all', '5', '1'], true, true],
            'other quantity' => [['all', 'all', '9', '8'], true, true],
            'other group' => [['all', '2', '5', '8'], true, true],
            'blank website is not written' => [['', 'all', '5', '1'], true, false],
            'website as stored' => [['base', '2', '5', '6'], false, false],
            'website with another price' => [['base', '2', '5', '8'], false, true],
            'website counts as all when prices are global' => [['base', 'all', '5', '8'], true, false],
            'unknown website' => [['nowhere', 'all', '5', '8'], false, true],
        ];
    }

    public function testANewProductMayNotGetATierPrice(): void
    {
        $this->assertTrue($this->column()->changesPrice(['_tier_price_website' => 'all', '_tier_price_price' => '8'], null));
        $this->assertFalse($this->column()->changesPrice(['name' => 'x'], null));
    }

    private function column(bool $isPriceGlobal = true): TierPriceColumns
    {
        return new TierPriceColumns(
            $this->database(),
            $this->metadataPool(),
            $this->catalogData($isPriceGlobal),
            $this->storeManager()
        );
    }
}
