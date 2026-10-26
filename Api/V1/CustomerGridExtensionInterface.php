<?php

declare(strict_types=1);

namespace Nebula\Theme\Api\V1;

use Magento\Customer\Model\ResourceModel\Customer\Collection;

/**
 * Lets another package add a column to the admin customer grid, and filter on it.
 *
 * WHY THIS EXISTS
 *
 * `CustomerGridProvider` builds its collection from customer ATTRIBUTES: it selects them, and it
 * filters with `addAttributeToFilter`. That is the right shape for everything the free package
 * shows, and it is a closed door to everything else. A package wanting to show something that is
 * not an attribute (a count from its own table, a flag from a joined row) has three bad options:
 * replace the provider by DI preference and break the next package that does the same, post-process
 * the rows and lose filtering and pagination, or copy the provider and let the two drift.
 *
 * The concrete case was passkeys and two-step verification per customer. Showing them is easy;
 * FILTERING on them is the part support actually needs, because "show me every customer with
 * two-step on" is the question somebody asks when a customer says they cannot sign in. Filtering
 * has to happen in the query, which means it has to happen in here.
 *
 * WHY IT IS NOT A GENERIC GRID EXTENSION
 *
 * Because one grid needed it. A general "extend any Nebula grid" contract can be lifted out of this
 * when a second grid asks, and will be better for having two cases to answer to. Naming it for the
 * customer grid keeps the promise small and honest until then.
 *
 * IMPLEMENTATIONS MUST BE CHEAP
 *
 * `extend()` runs on every load of the customer grid, including the ones nobody filtered. Joining a
 * table is fine; a query per row is not.
 */
interface CustomerGridExtensionInterface
{
    /**
     * Add whatever this extension contributes to the collection: joins, computed columns.
     *
     * Called once, after the free package's own joins and before any filter or sort is applied, so
     * an aliased column added here is available to both.
     */
    public function extend(Collection $collection): void;

    /**
     * Whether this extension owns a grid filter field.
     *
     * The provider asks before falling back to `addAttributeToFilter`, which would otherwise throw
     * on a field that is not a customer attribute.
     */
    public function handlesFilter(string $field): bool;

    /**
     * Apply a filter this extension claimed.
     *
     * Only called for fields `handlesFilter()` returned true for.
     */
    public function applyFilter(Collection $collection, string $field, mixed $value): void;
}
