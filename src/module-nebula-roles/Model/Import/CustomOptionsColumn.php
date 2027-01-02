<?php

declare(strict_types=1);

namespace Nebula\Roles\Model\Import;

use Magento\Catalog\Helper\Data as CatalogData;
use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\CatalogImportExport\Model\Import\Product\Option;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Compares the `custom_options` column of a product import row with the stored options.
 *
 * Core finds the stored option by type and title, and the stored value by title. An amount that is left out
 * is not written.
 */
class CustomOptionsColumn
{
    private const TYPES_WITH_VALUES = ['drop_down', 'radio', 'checkbox', 'multiple'];

    /** @var \WeakMap<ImportProduct, array{sku: string, ids: array<string, int[]>}> what each place in the cell was matched with */
    private \WeakMap $matched;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CatalogData $catalogData,
        private readonly StoreManagerInterface $storeManager
    ) {
        $this->matched = new \WeakMap();
    }

    /**
     * Has to see every row: core merges the options of consecutive rows of one product by their place in the
     * cell, until a row without options.
     *
     * @param array<string, mixed> $row
     * @param int|null $linkId null for a product that does not exist yet
     */
    public function changesPrice(ImportProduct $import, array $row, ?int $linkId): bool
    {
        $sku = mb_strtolower((string) ($row['sku'] ?? ''));
        if (empty($row['custom_options']) || ($this->matched[$import]['sku'] ?? null) !== $sku) {
            $this->matched[$import] = ['sku' => $sku, 'ids' => []];
        }

        if (!array_key_exists('custom_options', $row)) {
            return false;
        }

        $cell = $row['custom_options'];
        $stored = $linkId === null ? [] : $this->stored($linkId);

        // Core removes every option of the product then.
        if (!$cell || is_string($cell) && trim($cell) === $import->getEmptyAttributeValueConstant()) {
            return $this->hasPrice($stored);
        }

        /** @var array<int, array<string, mixed>> $lines */
        $lines = (new \ReflectionMethod(Option::class, '_getMultiRowFormat'))->invoke($import->getOptionEntity(), $row);

        return $lines !== [] && ($this->hasLegacyColumn($row) || $this->linesChangePrice($import, $lines, $stored));
    }

    /**
     * Core lets these columns override what the cell says.
     *
     * @param array<string, mixed> $row
     */
    private function hasLegacyColumn(array $row): bool
    {
        foreach (array_keys($row) as $column) {
            if (str_starts_with((string) $column, Option::COLUMN_PREFIX)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $lines one per option, and one per value of an option with values
     * @param array<int, array{type: string, titles: array<int, string>, prices: array<int, array{0: string, 1: string}>, values: array<int, mixed>}> $stored
     */
    private function linesChangePrice(ImportProduct $import, array $lines, array $stored): bool
    {
        $storeCode = (string) ($lines[0][Option::COLUMN_STORE] ?? '');
        $storeId = $storeCode === '' ? 0 : (int) $this->storeManager->getStore($storeCode)->getId();
        $priceStoreId = $this->catalogData->isPriceGlobal() ? 0 : $storeId;
        $option = $value = -1;
        $type = null;
        $matches = [];

        foreach ($lines as $line) {
            if (!empty($line[Option::COLUMN_TYPE])) {
                $option++;
                $type = $line[Option::COLUMN_TYPE];
                $matches = $this->matchPlace($import, 'option' . $option, $stored, static fn (array $candidate): bool =>
                    $candidate['type'] === $type
                    && ($candidate['titles'][$storeId] ?? null) === $line[Option::COLUMN_TITLE]);

                if (
                    $matches === null
                    || array_filter($matches, static fn (array $match): bool => $match['type'] !== $type) !== []
                    || !in_array($type, self::TYPES_WITH_VALUES, true)
                    && $this->differs($line[Option::COLUMN_PREFIX . 'price'] ?? '', $matches, $priceStoreId)
                ) {
                    return true;
                }
            }

            // Without an option before it, core adds the value to an option of an earlier product.
            if ($type === null && !empty($line[Option::COLUMN_ROW_TITLE])) {
                return true;
            }

            if (empty($line[Option::COLUMN_ROW_TITLE]) || !in_array($type, self::TYPES_WITH_VALUES, true)) {
                continue;
            }

            $value++;
            $values = $this->matchPlace(
                $import,
                'value' . $value,
                array_replace([], ...array_column($matches, 'values')),
                static fn (array $candidate): bool =>
                    ($candidate['titles'][$storeId] ?? $candidate['titles'][0] ?? null) === $line[Option::COLUMN_ROW_TITLE]
            );

            if ($values === null || $this->differs($line[Option::COLUMN_ROW_PRICE] ?? '', $values, $priceStoreId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The stored items a place in the cell stands for: those that match, or else what an earlier row of the
     * product matched there.
     *
     * @param array<int, array<string, mixed>> $stored
     * @return array<int, array<string, mixed>>|null null when an earlier row matched something else
     */
    private function matchPlace(ImportProduct $import, string $place, array $stored, callable $isMatch): ?array
    {
        $state = $this->matched[$import];
        $earlier = $state['ids'][$place] ?? null;
        $matches = array_filter($stored, $isMatch);

        if ($matches === []) {
            return array_intersect_key($stored, array_flip($earlier ?? []));
        }

        $state['ids'][$place] = array_keys($matches);
        $this->matched[$import] = $state;

        return $earlier === null || $earlier === array_keys($matches) ? $matches : null;
    }

    /**
     * @param array<int, array<string, mixed>> $matches stored options or values, none for a new one
     */
    private function differs(mixed $amount, array $matches, int $storeId): bool
    {
        $amount = (string) $amount;
        if ($amount === '') {
            return false;
        }

        $price = [(float) rtrim($amount, '%'), str_ends_with($amount, '%') ? 'percent' : 'fixed'];

        foreach ($matches ?: [['prices' => []]] as $match) {
            [$stored, $type] = $match['prices'][$storeId] ?? $match['prices'][0] ?? [0, 'fixed'];

            if (abs($price[0] - (float) $stored) >= 0.00001 || $price[0] !== 0.0 && $price[1] !== $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, array{prices: array<int, array{0: string, 1: string}>, values: array<int, mixed>}> $stored
     */
    private function hasPrice(array $stored): bool
    {
        foreach ($stored as $option) {
            foreach ([$option, ...$option['values']] as $priced) {
                foreach ($priced['prices'] as [$amount]) {
                    if ((float) $amount !== 0.0) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @return array<int, array{type: string, titles: array<int, string>, prices: array<int, array{0: string, 1: string}>, values: array<int, mixed>}>
     */
    private function stored(int $linkId): array
    {
        $connection = $this->resource->getConnection();
        $options = [];

        $rows = $connection->fetchPairs(
            $connection->select()
                ->from($this->resource->getTableName('catalog_product_option'), ['option_id', 'type'])
                ->where('product_id = ?', $linkId)
        );
        foreach ($rows as $id => $type) {
            $options[(int) $id] = ['type' => (string) $type, 'titles' => [], 'prices' => [], 'values' => []];
        }

        if ($options === []) {
            return [];
        }

        $options = $this->withTitlesAndPrices($options, 'option_id', 'option');
        $values = array_map(intval(...), $connection->fetchPairs(
            $connection->select()
                ->from($this->resource->getTableName('catalog_product_option_type_value'), ['option_type_id', 'option_id'])
                ->where('option_id IN (?)', array_keys($options), \Zend_Db::INT_TYPE)
        ));

        $valueData = array_map(static fn (): array => ['titles' => [], 'prices' => []], $values);
        foreach ($valueData === [] ? [] : $this->withTitlesAndPrices($valueData, 'option_type_id', 'option_type') as $id => $data) {
            $options[$values[$id]]['values'][$id] = $data;
        }

        return $options;
    }

    /**
     * @param array<int, array<string, mixed>> $items by id
     * @return array<int, array<string, mixed>>
     */
    private function withTitlesAndPrices(array $items, string $idField, string $table): array
    {
        $connection = $this->resource->getConnection();
        $read = fn (string $suffix, array $columns): array => $connection->fetchAll(
            $connection->select()
                ->from(
                    $this->resource->getTableName('catalog_product_' . $table . $suffix),
                    ['id' => $idField, 'store_id', ...$columns]
                )
                ->where($idField . ' IN (?)', array_keys($items), \Zend_Db::INT_TYPE)
        );

        foreach ($read('_title', ['title']) as $row) {
            $items[(int) $row['id']]['titles'][(int) $row['store_id']] = $row['title'];
        }
        foreach ($read('_price', ['price', 'price_type']) as $row) {
            $items[(int) $row['id']]['prices'][(int) $row['store_id']] = [$row['price'], $row['price_type']];
        }

        return $items;
    }
}
