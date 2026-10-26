<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Api\V1;

/**
 * Where a store view keeps a product order of its own for a category.
 *
 * The third seam between the free merchandiser and Nebula Pro, and the only one
 * that is a preference rather than a pool, because a category has one place its
 * store orders live or none. The free package's answer is
 * {@see \Nebula\Merchandiser\Model\Assignment\GlobalOrderOnly}: one order shared by
 * every store view, which is what Magento itself does. With that answer the
 * merchandiser shows no store view switcher and behaves exactly as it always has.
 *
 * Only the order is per store view. Membership stays global: a product is in a
 * category or it is not, in every store view, and nothing here may add or remove
 * one. A store order is therefore always read against the global positions the
 * caller passes in, so a product assigned after the store order was taken still
 * shows up and a product removed since is never resurrected.
 */
interface StoreOrderInterface
{
    /**
     * Whether a store view can have an order of its own on this install. When
     * false, every other method describes or refuses a store order that cannot exist.
     */
    public function isSupported(): bool;

    /**
     * The store views that have their own order for the category.
     *
     * @return list<int>
     */
    public function storeIds(int $categoryId): array;

    /**
     * The store view's order: every global assignment, at the store view's own
     * position where it has one.
     *
     * @param array<int, int> $global every assignment, `product_id => position`
     * @return array<int, int> `product_id => position`, ordered by position then
     *         product id; `$global` itself when the store view has no order of its own
     */
    public function positions(int $categoryId, int $storeId, array $global): array;

    /**
     * Set the given products' positions in the store view's order, starting that
     * order from `$global` when the store view has none yet.
     *
     * @param array<int, int> $moves `product_id => position`, products already assigned
     * @param array<int, int> $global every assignment, `product_id => position`
     * @throws \Magento\Framework\Exception\LocalizedException when store orders are not supported
     */
    public function move(int $categoryId, int $storeId, array $moves, array $global): void;

    /**
     * Drop the store view's own order, so it shows the global order again.
     *
     * @throws \Magento\Framework\Exception\LocalizedException when store orders are not supported
     */
    public function reset(int $categoryId, int $storeId): void;
}
