<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Api\V1;

/**
 * A way of ordering the products in a category.
 *
 * This is the seam between the free merchandiser and Nebula Pro. The free
 * package ships exactly one implementation, {@see \Nebula\Merchandiser\Model\Strategy\ManualStrategy},
 * and resolves the rest from a DI pool. Pro adds entries to that pool
 * (bestsellers, most viewed, newest, stock, price, attribute) and nothing else
 * changes: the free package never names Pro, never checks a licence, and with
 * Pro absent the toolbar simply offers Manual.
 *
 * An implementation is a pure function of the ids it is given. It does not
 * write, it does not read the request, and it must return every id it was
 * given exactly once — {@see \Nebula\Merchandiser\Model\Strategy\StrategyPool}
 * enforces that, so a strategy that loses or duplicates products is a failed
 * save rather than a silently mangled category.
 */
interface OrderStrategyInterface
{
    /**
     * Stable identifier, used in configuration and stored on the rule. Lower
     * case, no spaces (`manual`, `bestsellers_30d`).
     */
    public function getCode(): string;

    /**
     * Human label for the toolbar. Translated by the caller.
     */
    public function getLabel(): string;

    /**
     * Order the given product ids.
     *
     * @param list<int> $productIds every product assigned to the category
     * @param int $categoryId
     * @param int $storeId scope the strategy should measure in, 0 for admin
     * @return list<int> the same ids, reordered
     */
    public function order(array $productIds, int $categoryId, int $storeId): array;
}
