<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

use Magento\Framework\App\ResourceConnection;
use Nebula\Theme\Model\OptionSource\CategoryPathOptions;

/**
 * Category names for a page of products, in one query.
 *
 * Reads `catalog_category_product`, the table an admin writes to, and never
 * `catalog_category_product_index_store<n>`. Two independent reasons: the index
 * drops disabled, out-of-stock and not-visible-individually products, so a
 * merchant would not see the disabled product they went looking for; and the
 * product grid reads at store 0, for which no index table exists.
 *
 * The reference extension this feature follows resolves a category per row
 * through the repository, which is roughly fifty entity loads on a twenty-row
 * page. This is one query for the page plus the category tree the filter
 * dropdown has already loaded.
 */
class CategoryNameMap
{
    /**
     * @param \Magento\Framework\App\ResourceConnection $resource
     * @param \Nebula\Theme\Model\OptionSource\CategoryPathOptions $categories
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CategoryPathOptions $categories
    ) {
    }

    /**
     * Category names per product, in the tree order the names were loaded in.
     *
     * A product assigned to a category that no longer resolves to a name (mid
     * delete, or a row the tree repair has not reached) contributes nothing
     * rather than an empty string, so the cell never renders a stray comma.
     *
     * @param array<int, int> $productIds
     * @return array<int, list<string>> Product id to category names.
     */
    public function forProducts(array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if ($ids === []) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName('catalog_category_product'), ['product_id', 'category_id'])
            ->where('product_id IN (?)', $ids);

        $assignments = [];
        foreach ($connection->fetchAll($select) as $row) {
            $assignments[(int) $row['product_id']][] = (int) $row['category_id'];
        }

        $names = $this->categories->getNames();
        // Tree position per category, so every product's list comes out in one
        // stable order and two rows holding the same categories read the same.
        $order = array_flip(array_keys($names));
        $result = [];

        foreach ($assignments as $productId => $categoryIds) {
            $known = array_values(array_filter(
                $categoryIds,
                static fn (int $categoryId): bool => isset($names[$categoryId])
            ));
            usort($known, static fn (int $a, int $b): int => $order[$a] <=> $order[$b]);

            $result[$productId] = array_map(static fn (int $categoryId): string => $names[$categoryId], $known);
        }

        return $result;
    }
}
