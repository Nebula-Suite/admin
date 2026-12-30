<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\App\Request\Http;
use Nebula\Theme\Model\Product\SourceItemRows;

/**
 * The stock part of a posted product form: whether it differs from what is stored, and how to replace it with that.
 *
 * Works on the request because core reads stock from it in several places after the product is initialized:
 * the product data, the per-source rows and the variations matrix.
 */
class PostedStock
{
    private const MATRIX = 'configurable-matrix-serialized';

    public function __construct(
        private readonly StockRegistryInterface $stockRegistry,
        private readonly SourceItemRows $sourceItemRows
    ) {
    }

    /**
     * @param Http $request
     * @param ProductInterface|null $stored null for a new product
     * @return bool
     */
    public function changesStock(Http $request, ?ProductInterface $stored): bool
    {
        $values = $stored === null ? [] : StockValues::of($this->stockRegistry->getStockItem((int) $stored->getId()));

        // Core reads the product from both, and a query string value wins over the posted one in getParam().
        foreach ([$request->getPost('product'), $request->getParam('product')] as $product) {
            foreach (['stock_data', 'quantity_and_stock_status'] as $key) {
                if (is_array($product) && $this->differs($product[$key] ?? null, $values)) {
                    return true;
                }
            }
        }

        return $this->changesSources($request, $stored) || $this->changesVariations($request);
    }

    /**
     * Puts the stored stock into the request, so fields the form left out are not saved as empty.
     *
     * @param Http $request
     * @param ProductInterface|null $stored null for a new product
     * @return void
     */
    public function keepStored(Http $request, ?ProductInterface $stored): void
    {
        $product = (array) ($request->getPost('product') ?? []);
        unset($product['quantity_and_stock_status']);
        $product['stock_data'] = $stored === null
            ? array_fill_keys(StockValues::USE_CONFIG, 1)
            : StockValues::of($this->stockRegistry->getStockItem((int) $stored->getId()));
        $this->write($request, 'product', $product);

        $sources = (array) ($request->getParam('sources') ?? []);
        unset($sources['assigned_sources']);
        if ($stored !== null && $this->sourceItemRows->isPerSource((string) $stored->getTypeId())) {
            $sources['assigned_sources'] = $this->sourceItemRows->forSku((string) $stored->getSku());
        }
        $this->write($request, 'sources', $sources);

        $rows = $this->variations($request);
        if ($rows !== []) {
            foreach ($rows as &$row) {
                unset($row['qty'], $row['quantity_per_source']);
            }
            unset($row);
            $this->write($request, self::MATRIX, (string) json_encode($rows));
        }
    }

    /**
     * @param mixed $posted
     * @param array<string, mixed> $stored
     * @return bool
     */
    private function differs(mixed $posted, array $stored): bool
    {
        if (!is_array($posted)) {
            return false;
        }

        foreach (array_intersect_key($posted, array_flip(StockValues::CODES)) as $code => $value) {
            if (!is_scalar($value) || !ValueComparator::same($value, $stored[$code] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Http $request
     * @param ProductInterface|null $stored
     * @return bool
     */
    private function changesSources(Http $request, ?ProductInterface $stored): bool
    {
        $sources = $request->getParam('sources');
        if (!is_array($sources) || !array_key_exists('assigned_sources', $sources)) {
            return false;
        }

        $posted = $sources['assigned_sources'];
        // With one source core's form posts none, yet still saves the rows when they are there.
        if ($stored === null || !$this->sourceItemRows->isPerSource((string) $stored->getTypeId())) {
            return !empty($posted);
        }

        $rows = array_column($this->sourceItemRows->forSku((string) $stored->getSku()), null, 'source_code');
        if (!is_array($posted) || count($posted) !== count($rows)) {
            return true;
        }

        $seen = [];
        foreach ($posted as $row) {
            $code = is_array($row) && is_scalar($row['source_code'] ?? null) ? (string) $row['source_code'] : '';
            if (!isset($rows[$code]) || isset($seen[$code])) {
                return true;
            }
            $seen[$code] = true;
            $aliases = ['qty' => 'quantity', 'source_status' => 'status'];
            foreach (['quantity', 'qty', 'status', 'source_status', 'notify_stock_qty', 'notify_stock_qty_use_default'] as $key) {
                // The stored rows carry source_status too, as whether the source itself is enabled.
                $old = $key === 'source_status' && array_key_exists('status', $row)
                    ? $row[$key] ?? null
                    : $rows[$code][$aliases[$key] ?? $key] ?? null;
                if (array_key_exists($key, $row) && (!is_scalar($row[$key]) || !ValueComparator::same($row[$key], $old))) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param Http $request
     * @return bool
     */
    private function changesVariations(Http $request): bool
    {
        foreach ($this->variations($request) as $row) {
            if (!empty($row['quantity_per_source'])) {
                return true;
            }
            $qty = $row['qty'] ?? null;
            if ($qty === null || $qty === '') {
                continue;
            }
            $old = empty($row['newProduct'])
                ? $this->stockRegistry->getStockItem((int) ($row['id'] ?? 0))->getQty()
                : 0;
            if (!is_scalar($qty) || !ValueComparator::same($qty, (float) $old)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Http $request
     * @return array<int|string, array<string, mixed>>
     */
    private function variations(Http $request): array
    {
        $matrix = $request->getParam(self::MATRIX);
        $rows = is_string($matrix) ? json_decode($matrix, true) : null;

        return is_array($rows) ? array_filter($rows, 'is_array') : [];
    }

    /**
     * @param Http $request
     * @param string $name
     * @param mixed $value
     * @return void
     */
    private function write(Http $request, string $name, mixed $value): void
    {
        $request->setPostValue($name, $value);
        $request->setParam($name, $value);
    }
}
