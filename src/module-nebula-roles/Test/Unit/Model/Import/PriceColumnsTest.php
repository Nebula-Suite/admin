<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model\Import;

use Nebula\Roles\Model\Import\BundleColumns;
use Nebula\Roles\Model\Import\CustomOptionsColumn;
use Nebula\Roles\Model\Import\DownloadableLinksColumn;
use Nebula\Roles\Model\Import\PriceColumns;
use Nebula\Roles\Model\Import\StoredProduct;
use Nebula\Roles\Model\Import\TierPriceColumns;
use PHPUnit\Framework\Attributes\DataProvider;

final class PriceColumnsTest extends ImportColumnTestCase
{
    /** @var array<string, bool> */
    private array $changed = [];

    /** @var array<int, int|null> */
    private array $comparedWith = [];

    public function testTheColumnThatChangesAPriceIsNamed(): void
    {
        foreach (
            [
                ['options', 'simple', 'custom_options'],
                ['tier', 'simple', 'tier_price'],
                ['bundleType', 'bundle', 'bundle_price_type'],
                ['bundle', 'bundle', 'bundle_values'],
                ['linkMode', 'downloadable', 'downloadable_links'],
                ['links', 'downloadable', 'downloadable_links'],
            ] as [$part, $type, $column]
        ) {
            $this->changed = [$part => true];

            $this->assertSame($column, $this->findChanged(new StoredProduct(9, $type, [])), $part);
        }

        $this->changed = [];

        $this->assertNull($this->findChanged(new StoredProduct(9, 'bundle', [])));
        $this->assertNull($this->findChanged(new StoredProduct(9, 'downloadable', [])));
    }

    public function testBundleAndLinkColumnsCountOnlyForTheirProductType(): void
    {
        $this->changed = ['bundleType' => true, 'bundle' => true, 'linkMode' => true, 'links' => true];

        $this->assertNull($this->findChanged(new StoredProduct(9, 'simple', []), ['product_type' => 'bundle']));
    }

    public function testANewProductIsReadByTheTypeInTheFile(): void
    {
        $this->changed = ['bundle' => true, 'bundleType' => true, 'linkMode' => true];

        $this->assertSame('bundle_values', $this->findChanged(null, ['product_type' => 'bundle']));
        $this->assertNull($this->findChanged(null, ['product_type' => 'downloadable']));
        $this->assertSame([null], array_values(array_unique($this->comparedWith)));
    }

    public function testReplaceComparesWithAProductThatHasNothing(): void
    {
        $this->findChanged(new StoredProduct(9, 'simple', []), [], true);
        $this->assertSame([null, null], $this->comparedWith);

        $this->comparedWith = [];
        $this->findChanged(new StoredProduct(9, 'simple', []));
        $this->assertSame([9, 9], $this->comparedWith);
    }

    #[DataProvider('priceTables')]
    public function testAStoredPriceIsFoundInEveryTable(string $table): void
    {
        $this->assertFalse($this->columns()->hasPriceRows(9));

        $this->tables[$table] = [['value' => '1']];

        $this->assertTrue($this->columns()->hasPriceRows(9));
    }

    /**
     * @return array<int, array{0: string}>
     */
    public static function priceTables(): array
    {
        return [
            ['catalog_product_entity_tier_price'],
            ['catalog_product_option'],
            ['catalog_product_bundle_selection'],
            ['catalog_product_bundle_selection_price'],
            ['downloadable_link'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function findChanged(?StoredProduct $stored, array $row = [], bool $isReplace = false): ?string
    {
        return $this->columns()->findChanged($this->import(), $row, $stored, $isReplace);
    }

    private function columns(): PriceColumns
    {
        $options = $this->createStub(CustomOptionsColumn::class);
        $options->method('changesPrice')->willReturnCallback(fn ($import, $row, $linkId) => $this->compare('options', $linkId));
        $tier = $this->createStub(TierPriceColumns::class);
        $tier->method('changesPrice')->willReturnCallback(fn ($row, $linkId) => $this->compare('tier', $linkId));
        $bundle = $this->createStub(BundleColumns::class);
        $bundle->method('changesPriceType')->willReturnCallback(fn () => $this->changed['bundleType'] ?? false);
        $bundle->method('changesPrice')->willReturnCallback(fn () => $this->changed['bundle'] ?? false);
        $links = $this->createStub(DownloadableLinksColumn::class);
        $links->method('changesPurchaseMode')->willReturnCallback(fn () => $this->changed['linkMode'] ?? false);
        $links->method('changesPrice')->willReturnCallback(fn () => $this->changed['links'] ?? false);

        return new PriceColumns($options, $tier, $bundle, $links, $this->database(), $this->metadataPool());
    }

    private function compare(string $part, ?int $linkId): bool
    {
        $this->comparedWith[] = $linkId;

        return $this->changed[$part] ?? false;
    }
}
