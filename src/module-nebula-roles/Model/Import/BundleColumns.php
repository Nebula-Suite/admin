<?php

declare(strict_types=1);

namespace Nebula\Roles\Model\Import;

use Magento\Bundle\Model\Product\Price as BundlePrice;
use Magento\Catalog\Helper\Data as CatalogData;
use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Compares the bundle columns of a product import row with the stored bundle.
 *
 * Core finds the stored item by option title and SKU. An amount that is left out keeps the stored one, but a
 * price type that is left out becomes a percentage.
 */
class BundleColumns
{
    private const FIXED = 'fixed';
    private const WEBSITE_PRICE = 'price_website_';

    /** Core writes these to the item as they are, so the cell could name an item of another bundle. */
    private const IDS = ['selection_id', 'option_id', 'parent_id', 'parent_product_id', 'product_id'];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CatalogData $catalogData,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param array<string, mixed> $row
     * @param mixed $stored the stored `price_type`
     * @param bool $isReplace whether a blank column sets the default, which is dynamic
     */
    public function changesPriceType(array $row, mixed $stored, bool $isReplace): bool
    {
        $submitted = array_filter(
            [$row['bundle_price_type'] ?? null, $row['price_type'] ?? null],
            static fn (mixed $value): bool => $value !== null && $value !== ''
        );

        foreach ($submitted ?: ($isReplace ? [null] : []) as $value) {
            $type = $value === self::FIXED ? BundlePrice::PRICE_TYPE_FIXED : BundlePrice::PRICE_TYPE_DYNAMIC;
            if ($type !== (int) $stored) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $row
     * @param int|null $linkId null for a product that does not exist yet
     */
    public function changesPrice(ImportProduct $import, array $row, ?int $linkId): bool
    {
        $items = $this->items($import, $row['bundle_values'] ?? null);
        $stored = $items === [] || $linkId === null ? [] : $this->stored($linkId);

        foreach ($items as $item) {
            if (array_intersect(self::IDS, array_keys($item)) !== []) {
                return true;
            }

            if (!isset($item['sku'], $item['name'])) {
                continue;
            }

            $matches = array_filter($stored, static fn (array $candidate): bool =>
                $candidate['title'] === $item['name'] && $candidate['sku'] === $item['sku']);

            if ($this->differs($item, $matches)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $item
     * @param array<int, array<string, mixed>> $matches none for a new item
     */
    private function differs(array $item, array $matches): bool
    {
        $type = ($item['price_type'] ?? null) === self::FIXED ? self::FIXED : 'percent';
        $websitePrices = $this->websitePrices($item);

        foreach ($matches ?: [['price' => [0, self::FIXED], 'websites' => []]] as $match) {
            if (!$this->isSame([$item['price'] ?? $match['price'][0], $type], $match['price'])) {
                return true;
            }
            foreach ($websitePrices as $websiteId => $price) {
                if (!$this->isSame($price, $match['websites'][$websiteId] ?? $match['price'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array{0: mixed, 1: string} $new
     * @param array{0: mixed, 1: string} $stored
     */
    private function isSame(array $new, array $stored): bool
    {
        return abs((float) $new[0] - (float) $stored[0]) < 0.00001
            && ((float) $new[0] === 0.0 || $new[1] === $stored[1]);
    }

    /**
     * @param array<string, mixed> $item
     * @return array<int, array{0: mixed, 1: string}> amount and type by website
     */
    private function websitePrices(array $item): array
    {
        $prices = [];

        foreach ($this->catalogData->isPriceGlobal() ? [] : $item as $key => $value) {
            if (!str_starts_with((string) $key, self::WEBSITE_PRICE) || !is_numeric(trim((string) $value))) {
                continue;
            }

            $code = substr((string) $key, strlen(self::WEBSITE_PRICE));
            $type = $item['price_type_website_' . $code] ?? $item['price_type'] ?? null;

            try {
                $websiteId = (int) $this->storeManager->getWebsite($code)->getId();
            } catch (LocalizedException) {
                $websiteId = 0;
            }
            $prices[$websiteId] = [$value, $type === self::FIXED ? self::FIXED : 'percent'];
        }

        return $prices;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function items(ImportProduct $import, mixed $cell): array
    {
        if (empty($cell)) {
            return [];
        }
        if (is_array($cell)) {
            return array_values(array_filter($cell, is_array(...)));
        }

        $separator = $import->getMultipleValueSeparator();
        $items = [];

        foreach (explode(ImportProduct::PSEUDO_MULTI_LINE_SEPARATOR, str_replace(';', $separator, (string) $cell)) as $line) {
            $item = [];
            foreach (explode($separator, $line) as $pair) {
                [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, null);
                if ($value !== null) {
                    $item[$key] = $value;
                }
            }
            $items[] = $item;
        }

        return $items;
    }

    /**
     * @return array<int, array<string, mixed>> one entry per item and title of its option
     */
    private function stored(int $linkId): array
    {
        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()
                ->from(
                    ['item' => $this->resource->getTableName('catalog_product_bundle_selection')],
                    ['selection_id', 'price' => 'selection_price_value', 'type' => 'selection_price_type']
                )
                ->join(
                    ['product' => $this->resource->getTableName('catalog_product_entity')],
                    'product.entity_id = item.product_id',
                    ['sku']
                )
                ->join(
                    ['title' => $this->resource->getTableName('catalog_product_bundle_option_value')],
                    'title.option_id = item.option_id',
                    ['title']
                )
                ->where('item.parent_product_id = ?', $linkId)
        );
        $websiteRows = $connection->fetchAll(
            $connection->select()
                ->from(
                    $this->resource->getTableName('catalog_product_bundle_selection_price'),
                    ['selection_id', 'website_id', 'price' => 'selection_price_value', 'type' => 'selection_price_type']
                )
                ->where('parent_product_id = ?', $linkId)
        );

        $price = static fn (array $row): array => [$row['price'], (int) $row['type'] === 0 ? self::FIXED : 'percent'];
        $websites = [];
        foreach ($websiteRows as $row) {
            $websites[(int) $row['selection_id']][(int) $row['website_id']] = $price($row);
        }

        return array_map(static fn (array $row): array => [
            'title' => $row['title'],
            'sku' => $row['sku'],
            'price' => $price($row),
            'websites' => $websites[(int) $row['selection_id']] ?? [],
        ], $rows);
    }
}
