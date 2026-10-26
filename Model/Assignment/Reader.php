<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Assignment;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Nebula\Merchandiser\Api\V1\StoreOrderInterface;
use Nebula\Merchandiser\Model\Card\CardBadgePool;
use Nebula\Theme\ViewModel\ProductThumbnailResolver;

/**
 * Reads a category's product assignments, one page at a time.
 *
 * Two rules, and both exist because the tab this replaces broke them.
 *
 * **The assignment table is the source of truth.** The order and the membership
 * come from `catalog_category_product`, never from
 * `catalog_category_product_index_store<n>`. The index is a storefront
 * projection: it drops disabled, out-of-stock and not-visible-individually
 * products, so reading it showed 32 of a category's 347 products at store-view
 * scope. A merchandiser has to see the products a shopper cannot.
 *
 * **The page is a page, not the whole list.** {@see count()} answers separately
 * and always counts every row, so a caller can never mistake one page for the
 * complete set. That mistake is what deleted 247 assignments.
 *
 * Store scope still applies to the *product data* (name, price, status,
 * visibility), because a merchandiser working in a store view needs to see what
 * that store view shows. It never applies to membership. It applies to the order
 * only where a store view has an order of its own ({@see StoreOrderInterface}),
 * and that order is always laid over the global membership read here.
 */
class Reader
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly ProductCollectionFactory $productCollectionFactory,
        private readonly ProductThumbnailResolver $thumbnailResolver,
        private readonly CardBadgePool $badgePool,
        private readonly StoreOrderInterface $storeOrder
    ) {
    }

    /**
     * Every assignment for the category as `product_id => position`, ordered by
     * position then product id so the sequence is total and stable even when
     * positions collide (Magento allows duplicates and zeroes).
     *
     * @return array<int, int>
     */
    public function positions(int $categoryId): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName('catalog_category_product'), ['product_id', 'position'])
            ->where('category_id = ?', $categoryId)
            ->order(['position ASC', 'product_id ASC']);

        $rows = [];
        foreach ($connection->fetchAll($select) as $row) {
            $rows[(int) $row['product_id']] = (int) $row['position'];
        }

        return $rows;
    }

    /**
     * The store id whose order a store scoped request reads and writes: the store
     * view itself where store views can have their own order, else 0 (global).
     */
    public function orderScope(int $storeId): int
    {
        return $storeId > 0 && $this->storeOrder->isSupported() ? $storeId : 0;
    }

    /**
     * Whether the store view has its own order for the category, rather than
     * showing the global one.
     */
    public function hasOwnOrder(int $categoryId, int $storeId): bool
    {
        $storeId = $this->orderScope($storeId);

        return $storeId > 0 && in_array($storeId, $this->storeOrder->storeIds($categoryId), true);
    }

    /**
     * The store views with their own order for the category, empty where store
     * views cannot have one.
     *
     * @return list<int>
     */
    public function storesWithOwnOrder(int $categoryId): array
    {
        return $this->storeOrder->isSupported() ? $this->storeOrder->storeIds($categoryId) : [];
    }

    /**
     * {@see positions()} as the store view orders them: the same products, at the
     * store view's own positions where it has an order of its own.
     *
     * @return array<int, int> `product_id => position`, ordered by position then product id
     */
    public function scopedPositions(int $categoryId, int $storeId): array
    {
        $global = $this->positions($categoryId);
        $storeId = $this->orderScope($storeId);

        return $storeId === 0 ? $global : $this->storeOrder->positions($categoryId, $storeId, $global);
    }

    /**
     * How many products are assigned. Never derived from a page.
     */
    public function count(int $categoryId): int
    {
        $connection = $this->resource->getConnection();

        return (int) $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName('catalog_category_product'), ['COUNT(*)'])
                ->where('category_id = ?', $categoryId)
        );
    }

    /**
     * One page of assignments, hydrated with the product data the cards show.
     *
     * `rank` is the 1-based place in the whole category's order (position, then
     * product id), unchanged by a `q` filter, which narrows `total` and the page only.
     * In a store view with its own order, `position` and `rank` are that order's.
     *
     * @return array{
     *     items: list<array{
     *         id: int, sku: string, name: string, type_id: string, price: float|null,
     *         thumbnail: string, position: int, rank: int, status: int, visibility: int,
     *         qty: float|null, in_stock: bool,
     *         badges: list<array{label: string, tone: string}>
     *     }>,
     *     total: int,
     *     page: int,
     *     pageSize: int
     * }
     */
    public function page(
        int $categoryId,
        int $page,
        int $pageSize,
        int $storeId = 0,
        string $query = ''
    ): array {
        $page = max(1, $page);
        $pageSize = max(1, $pageSize);

        $query = trim($query);
        if ($this->hasOwnOrder($categoryId, $storeId)) {
            return $this->storePage($categoryId, $page, $pageSize, $storeId, $query);
        }

        $select = $this->assignmentSelect($categoryId, $query, $storeId);
        $total = $this->countSelect($select);

        $offset = ($page - 1) * $pageSize;
        $rows = $this->resource->getConnection()->fetchAll(
            (clone $select)
                ->columns(['product_id' => 'ccp.product_id', 'position' => 'ccp.position'])
                ->order(['ccp.position ASC', 'ccp.product_id ASC'])
                ->limit($pageSize, $offset)
        );
        $positions = [];
        foreach ($rows as $row) {
            $positions[(int) $row['product_id']] = (int) $row['position'];
        }
        $pageIds = array_keys($positions);
        $ranks = $query === '' ? $this->sliceRanks($pageIds, $offset) : $this->ranks($categoryId, $pageIds);

        return $this->pageResult($categoryId, $positions, $ranks, $storeId, $total, $page, $pageSize, $query);
    }

    /**
     * One page of a store view's own order.
     *
     * Paged in PHP rather than SQL: the order is the global membership with the
     * store view's positions laid over it, and that merge is the store order's to
     * make. Membership and the `q` filter still come from the assignment table, so
     * the page is exactly the products the global read would show, in this store
     * view's order.
     *
     * @return array{
     *     items: list<array{
     *         id: int, sku: string, name: string, type_id: string, price: float|null,
     *         thumbnail: string, position: int, rank: int, status: int, visibility: int,
     *         qty: float|null, in_stock: bool,
     *         badges: list<array{label: string, tone: string}>
     *     }>,
     *     total: int,
     *     page: int,
     *     pageSize: int,
     *     query: string
     * }
     */
    private function storePage(int $categoryId, int $page, int $pageSize, int $storeId, string $query): array
    {
        $order = $this->scopedPositions($categoryId, $storeId);
        $ids = array_keys($order);
        if ($query !== '') {
            $matching = array_flip(array_map('intval', $this->resource->getConnection()->fetchCol(
                $this->assignmentSelect($categoryId, $query, $storeId)->columns(['product_id' => 'ccp.product_id'])
            )));
            $ids = array_values(array_filter($ids, static fn (int $id): bool => isset($matching[$id])));
        }

        $rankOf = array_flip(array_keys($order));
        $positions = [];
        $ranks = [];
        foreach (array_slice($ids, ($page - 1) * $pageSize, $pageSize) as $id) {
            $positions[$id] = $order[$id];
            $ranks[$id] = $rankOf[$id] + 1;
        }

        return $this->pageResult($categoryId, $positions, $ranks, $storeId, count($ids), $page, $pageSize, $query);
    }

    /**
     * A page's rows hydrated and badged, in the response shape {@see page()} promises.
     *
     * @param array<int, int> $positions the page's products in order, `product_id => position`
     * @param array<int, int> $ranks
     * @return array{
     *     items: list<array{
     *         id: int, sku: string, name: string, type_id: string, price: float|null,
     *         thumbnail: string, position: int, rank: int, status: int, visibility: int,
     *         qty: float|null, in_stock: bool,
     *         badges: list<array{label: string, tone: string}>
     *     }>,
     *     total: int,
     *     page: int,
     *     pageSize: int,
     *     query: string
     * }
     */
    private function pageResult(
        int $categoryId,
        array $positions,
        array $ranks,
        int $storeId,
        int $total,
        int $page,
        int $pageSize,
        string $query
    ): array {
        $pageIds = array_keys($positions);
        $items = $pageIds === [] ? [] : $this->hydrate($pageIds, $positions, $ranks, $storeId);
        $badges = $this->badgePool->forPage(array_column($items, 'id'), $categoryId, $storeId);
        $items = array_map(
            static fn (array $item): array => $item + ['badges' => $badges[$item['id']] ?? []],
            $items
        );

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'pageSize' => $pageSize,
            'query' => $query,
        ];
    }

    /**
     * The category's assignments, narrowed to a name or SKU fragment when one is
     * given, with no columns or paging yet.
     *
     * Filtering narrows the *assignment set*, so it has to happen before paging
     * or "page 2 of the matches" is page 2 of something else. The match is a
     * subselect on the product collection's own filter, so the store-scoped name
     * lookup stays Magento's and nothing is pulled into PHP.
     */
    private function assignmentSelect(int $categoryId, string $query, int $storeId): Select
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['ccp' => $this->resource->getTableName('catalog_category_product')], [])
            ->where('ccp.category_id = ?', $categoryId);

        if ($query !== '') {
            $collection = $this->productCollectionFactory->create();
            $collection->setStoreId($storeId);
            $collection->addAttributeToFilter([
                ['attribute' => 'name', 'like' => '%' . $query . '%'],
                ['attribute' => 'sku', 'like' => '%' . $query . '%'],
            ]);
            $matching = $collection->getSelect()
                ->reset(Select::COLUMNS)
                ->columns('e.entity_id');
            $select->where('ccp.product_id IN (?)', $matching);
        }

        return $select;
    }

    private function countSelect(Select $select): int
    {
        return (int) $this->resource->getConnection()->fetchOne(
            (clone $select)->columns(['COUNT(*)'])
        );
    }

    /**
     * Unfiltered, a page is a contiguous slice of the whole order, so its ranks
     * follow from the offset and cost no query.
     *
     * @param list<int> $ids
     * @return array<int, int>
     */
    private function sliceRanks(array $ids, int $offset): array
    {
        $ranks = [];
        foreach ($ids as $index => $id) {
            $ranks[$id] = $offset + $index + 1;
        }

        return $ranks;
    }

    /**
     * The 1-based place of each given product in the whole category's order, as
     * a row number over the whole category, picked out for the page's ids.
     *
     * @param list<int> $ids
     * @return array<int, int>
     */
    private function ranks(int $categoryId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $ordered = $connection->select()
            ->from($this->resource->getTableName('catalog_category_product'), [
                'product_id',
                'rank' => new \Zend_Db_Expr('ROW_NUMBER() OVER (ORDER BY position ASC, product_id ASC)'),
            ])
            ->where('category_id = ?', $categoryId);
        $select = $connection->select()
            ->from(['ordered' => $ordered], ['product_id', 'rank'])
            ->where('ordered.product_id IN (?)', $ids);

        return array_map('intval', $connection->fetchPairs($select));
    }

    /**
     * Hydrate the given product ids, preserving the order they were given in.
     *
     * A product id can be assigned to a category and no longer exist as a
     * product (a delete that left the link behind, an import half-applied). The
     * collection simply will not return it, and the row is dropped here rather
     * than rendered as an empty card. It stays in the assignment table, so
     * nothing about this read deletes it.
     *
     * @param list<int> $ids
     * @param array<int, int> $positions
     * @param array<int, int> $ranks
     * @return list<array{
     *     id: int, sku: string, name: string, type_id: string, price: float|null,
     *     thumbnail: string, position: int, rank: int, status: int, visibility: int,
     *     qty: float|null, in_stock: bool
     * }>
     */
    private function hydrate(array $ids, array $positions, array $ranks, int $storeId): array
    {
        $collection = $this->productCollectionFactory->create();
        $collection->setStoreId($storeId);
        $collection->addAttributeToSelect(['name', 'sku', 'price', 'thumbnail', 'status', 'visibility']);
        $collection->addIdFilter($ids);
        $collection->joinField(
            'qty',
            'cataloginventory_stock_item',
            'qty',
            'product_id=entity_id',
            '{{table}}.stock_id=1',
            'left'
        );
        $collection->joinField(
            'is_in_stock',
            'cataloginventory_stock_item',
            'is_in_stock',
            'product_id=entity_id',
            '{{table}}.stock_id=1',
            'left'
        );

        $byId = [];
        foreach ($collection as $product) {
            $id = (int) $product->getId();
            $qty = $product->getData('qty');
            $byId[$id] = [
                'id' => $id,
                'sku' => (string) $product->getSku(),
                'name' => $this->readableName($product->getName()),
                // Carried so a card can say what a product *is*. A configurable
                // parent is otherwise a card with no badge at all, which reads
                // as "nothing to know about this one".
                'type_id' => (string) $product->getTypeId(),
                'price' => $product->getPrice() !== null ? (float) $product->getPrice() : null,
                'thumbnail' => $this->thumbnailResolver->resolve(
                    $product,
                    null,
                    ProductThumbnailResolver::ROLE_CARD
                ),
                'position' => $positions[$id] ?? 0,
                'rank' => $ranks[$id] ?? 0,
                'status' => (int) $product->getData('status'),
                'visibility' => (int) $product->getData('visibility'),
                'qty' => $qty !== null ? (float) $qty : null,
                'in_stock' => (bool) $product->getData('is_in_stock'),
            ];
        }

        $ordered = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $ordered[] = $byId[$id];
            }
        }

        return $ordered;
    }

    /**
     * A product name as a shopper sees it.
     *
     * Magento stores names as HTML, entities included — sample data ships
     * "Minerva LumaTech&trade; V-Tee" — and the storefront prints them into a
     * page, so a shopper reads "Minerva LumaTech(tm) V-Tee". These names travel
     * as JSON into Alpine's `x-text`, which sets textContent and parses nothing,
     * so the merchant was reading the entity itself while the shopper read the
     * symbol. Decoding here makes the two agree.
     *
     * Safe precisely because of where it lands: textContent never interprets
     * markup, so decoding cannot turn a name into an element. Nothing in this
     * module may render one of these as HTML.
     */
    private function readableName(?string $name): string
    {
        return html_entity_decode((string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
