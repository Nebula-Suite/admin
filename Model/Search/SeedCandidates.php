<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Search;

use Magento\Framework\App\ResourceConnection;

/**
 * Which products sit near a category in the tree, for seeding the "add products"
 * picker before anything is typed.
 *
 * Read from `catalog_category_product` joined to `catalog_category_entity`,
 * never from `catalog_category_product_index_store<n>`. The rule the rest of the
 * module reads membership under applies to reading candidates too: the index is
 * a storefront projection and drops disabled, out-of-stock and
 * not-visible-individually products, which are exactly the products a
 * merchandiser is most likely to be adding.
 *
 * ## The two neighbourhoods, and why subcategories come first
 *
 * A category is merchandised either as a landing page that aggregates its
 * children, or as a leaf holding part of a range. So there are two useful
 * neighbourhoods: what is *below* it and what is *beside* it.
 *
 * The design note this implements proposed beside-then-below, reasoning that
 * "beside" is empty for a root category. Measured against the sample data it is
 * not: category 2 carries all 1181 products directly, so "products in the
 * parent" resolves to the whole catalogue for every top-level category and the
 * fallback never fires where it was meant to. Below-then-beside was measured
 * instead, and every case lands somewhere useful:
 *
 * | Category | Below | Beside | Seeded with |
 * |---|---|---|---|
 * | 3, children 4/5/6 | 46 | 1181 | 46, from below |
 * | 11, no products, has children | ~982 | 1181 | ~982, from below |
 * | 4, leaf under 3 | 0 | 46 | 46, from beside |
 * | 8, leaf under 7 | 0 | ~800 | ~800, from beside |
 * | 37, top level, no children | 0 | skipped | the catalogue |
 *
 * "Beside" is the parent's whole subtree rather than the parent's direct
 * assignments, because the rest of a range lives in the sibling categories and
 * not usually on the parent itself. It is skipped when the parent is a store
 * root or the absolute root: the subtree of a store root is the catalogue, and
 * calling that "the surrounding categories" would be a label that lies.
 */
class SeedCandidates
{
    public const SCOPE_SUBCATEGORIES = 'subcategories';
    public const SCOPE_BRANCH = 'branch';
    public const SCOPE_CATALOGUE = 'catalogue';

    /**
     * The shallowest parent whose subtree is narrower than "everything". Level 0
     * is the absolute root and level 1 is a store root; both hold the entire
     * catalogue of their store.
     */
    private const MIN_BRANCH_LEVEL = 2;

    /** @var array<int, array{path: string, level: int}|null> */
    private array $memo = [];

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Products assigned anywhere below this category.
     *
     * @return list<int>
     */
    public function subcategories(int $categoryId): array
    {
        $category = $this->category($categoryId);
        if ($category === null) {
            return [];
        }

        return $this->productsUnder($category['path'], false);
    }

    /**
     * Products assigned to the parent category or anywhere below it — the branch
     * this category sits in, siblings included.
     *
     * @return list<int>
     */
    public function branch(int $categoryId): array
    {
        $category = $this->category($categoryId);
        if ($category === null || $category['level'] - 1 < self::MIN_BRANCH_LEVEL) {
            return [];
        }

        $separator = strrpos($category['path'], '/');
        if ($separator === false) {
            return [];
        }

        return $this->productsUnder(substr($category['path'], 0, $separator), true);
    }

    /**
     * Every product assigned under a path, optionally including the category the
     * path names.
     *
     * `path LIKE '1/2/3/%'` rather than `LIKE '1/2/3%'`, which also matches
     * 1/2/30. Paths are digits and slashes, so neither LIKE wildcard can appear
     * in one.
     *
     * @return list<int>
     */
    private function productsUnder(string $path, bool $includeSelf): array
    {
        $connection = $this->resource->getConnection();

        $where = $connection->quoteInto('cce.path LIKE ?', $path . '/%');
        if ($includeSelf) {
            $where .= ' OR ' . $connection->quoteInto('cce.path = ?', $path);
        }

        $select = $connection->select()
            ->distinct()
            ->from(
                ['ccp' => $this->resource->getTableName('catalog_category_product')],
                ['product_id']
            )
            ->join(
                ['cce' => $this->resource->getTableName('catalog_category_entity')],
                'cce.entity_id = ccp.category_id',
                []
            )
            ->where($where);

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * @return array{path: string, level: int}|null
     */
    private function category(int $categoryId): ?array
    {
        if (array_key_exists($categoryId, $this->memo)) {
            return $this->memo[$categoryId];
        }

        $connection = $this->resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->resource->getTableName('catalog_category_entity'), ['path', 'level'])
                ->where('entity_id = ?', $categoryId)
        );

        return $this->memo[$categoryId] = is_array($row) && $row !== []
            ? ['path' => (string) $row['path'], 'level' => (int) $row['level']]
            : null;
    }
}
