<?php

declare(strict_types=1);

namespace Nebula\Component\Api\V1;

/**
 * A searchable source of selectable items for the nebulaSelection picker. One
 * per entity (products, coupons, role users, ...). Registered by alias in
 * {@see \Nebula\Component\Model\Selection\SelectionSourceRegistry} and
 * served by the generic `nebula/selection/search` endpoint.
 *
 * AN IMPLEMENTATION MUST NOT WRITE TO THE SESSION. The `search` endpoint closes the admin session
 * before calling `search()`, so that eight pickers fetching at once overlap instead of queueing
 * behind one exclusive Redis lock (#252). After that close a session write is discarded with no
 * error, so an implementation that adds a message or stashes state would lose it, intermittently
 * and far from the cause. Read from the session freely; write nothing.
 */
interface SelectionSourceInterface
{
    /**
     * One page of items matching the (optional) query. An empty query browses.
     * Rows are plain maps; the identifying field is the picker's `value_key`.
     *
     * @param string $query   free-text filter, empty to browse
     * @param int    $page    1-based page number
     * @param int    $pageSize items per page
     * @param array<int, string|int> $exclude already-selected values to omit
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $page, int $pageSize, array $exclude): array;

    /**
     * Hydrate rows for a known set of stored values, so a saved selection can be
     * shown with proper labels (e.g. product names for stored SKUs) rather than
     * the bare stored values.
     *
     * @param array<int, string|int> $values
     * @return array<int, array<string, mixed>>
     */
    public function resolve(array $values): array;

    /**
     * Magento ACL resource required to use this source (checked by the endpoint).
     */
    public function getAclResource(): string;
}
