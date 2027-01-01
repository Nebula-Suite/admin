<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\ResourceModel;

use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

/**
 * Landing page persistence, including the store assignment rows.
 *
 * The store table is rewritten wholesale when the object carries an assignment, and left entirely
 * alone when it does not. Both halves matter.
 *
 * Rewriting rather than diffing is right because the assignment is small and the form always posts
 * all of it. But "the form always posts it" is not the same as "every save carries it": a page
 * loaded through the collection, or built by a script that only touches a title, has no store_ids
 * at all. Treating that absence as an empty selection deleted the rows, which deleted the URL
 * rewrites, which took the page off the storefront with nothing logged. This is the same shape as
 * the category merchandiser's diff, and the same rule applies: an absence is not an instruction.
 */
class LandingPage extends AbstractDb
{
    public const STORE_TABLE = 'nebula_landing_page_store';
    public const HUB_TABLE = 'nebula_landing_page_hub';
    public const URL_KEY_TABLE = 'nebula_landing_page_url_key';

    protected function _construct(): void
    {
        $this->_init('nebula_landing_page', LandingPageInterface::PAGE_ID);
    }

    /**
     * @param AbstractModel&LandingPageInterface $object
     */
    protected function _afterLoad(AbstractModel $object): self
    {
        $pageId = (int) $object->getId();
        if ($pageId > 0) {
            $object->setStoreIds($this->lookupStoreIds($pageId));
            $object->setHubPageIds($this->lookupHubPageIds($pageId));
            $object->replaceStoreUrlKeyMap($this->lookupStoreUrlKeys($pageId));
        }

        return $this;
    }

    /**
     * @param AbstractModel&LandingPageInterface $object
     */
    protected function _afterSave(AbstractModel $object): self
    {
        // The relations are written only when the object actually carries them. No store_ids
        // means this save is not about store assignment, and writing an empty set there is what
        // silently unpublished a page saved by anything but the form.
        if ($object->hasData(LandingPageInterface::STORE_IDS)) {
            $this->saveStoreIds((int) $object->getId(), $object->getStoreIds());
        }

        if ($object->hasData(LandingPageInterface::HUB_PAGE_IDS)) {
            $this->saveHubPageIds((int) $object->getId(), $object->getHubPageIds());
        }

        if ($object->hasData(LandingPageInterface::STORE_URL_KEYS)) {
            $this->saveStoreUrlKeys((int) $object->getId(), $object->storeUrlKeyMap());
        }

        return $this;
    }

    /**
     * Store view ids this page is assigned to. An empty result means the page was never assigned,
     * which the repository treats as "no store view", not as "all of them".
     *
     * @return int[]
     */
    public function lookupStoreIds(int $pageId): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getTable(self::STORE_TABLE), 'store_id')
            ->where('page_id = ?', $pageId);

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * Pages this hub lists, in the merchant's order.
     *
     * @return int[]
     */
    public function lookupHubPageIds(int $pageId): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getTable(self::HUB_TABLE), 'child_page_id')
            ->where('hub_page_id = ?', $pageId)
            ->order('position ASC')
            ->order('child_page_id ASC');

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * URL key per store view, keyed by store id.
     *
     * @return array<int, string>
     */
    public function lookupStoreUrlKeys(int $pageId): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getTable(self::URL_KEY_TABLE), ['store_id', 'url_key'])
            ->where('page_id = ?', $pageId);

        $keys = [];
        foreach ($connection->fetchPairs($select) as $storeId => $urlKey) {
            $keys[(int) $storeId] = (string) $urlKey;
        }

        return $keys;
    }

    /**
     * Another page, enabled or not, that answers to this URL key in this store view.
     *
     * A disabled page holds no url_rewrite row, so the rewrite table cannot see it. A page only
     * answers in the views it is assigned to (0 is all), so a leftover per view row does not count.
     * A page with no per view row yet answers with its url_key column.
     */
    public function findOtherPageUsingKey(string $urlKey, int $storeId, int $pageId): ?int
    {
        $connection = $this->getConnection();
        $perView = $connection->select()
            ->from(['own' => $this->getTable(self::URL_KEY_TABLE)], 'page_id')
            ->join(['assigned' => $this->getTable(self::STORE_TABLE)], 'assigned.page_id = own.page_id', [])
            ->where('own.store_id = ?', $storeId)
            ->where('assigned.store_id IN (?)', [0, $storeId])
            ->where('own.url_key = ?', $urlKey)
            ->where('own.page_id <> ?', $pageId);

        $fallback = $connection->select()
            ->from(['page' => $this->getMainTable()], 'page_id')
            ->join(['assigned' => $this->getTable(self::STORE_TABLE)], 'assigned.page_id = page.page_id', [])
            ->joinLeft(
                ['own' => $this->getTable(self::URL_KEY_TABLE)],
                $connection->quoteInto('own.page_id = page.page_id AND own.store_id = ?', $storeId),
                []
            )
            ->where('own.page_id IS NULL')
            ->where('assigned.store_id IN (?)', [0, $storeId])
            ->where('page.url_key = ?', $urlKey)
            ->where('page.page_id <> ?', $pageId);

        $found = (int) $connection->fetchOne((string) $connection->select()->union([$perView, $fallback])->limit(1));

        return $found > 0 ? $found : null;
    }

    /**
     * Pages whose storefront output changed because a campaign window opened or closed.
     *
     * Besides the page itself: the hubs that list it, and the pages it lists as a hub, which name
     * it in their breadcrumb. Neither carries the tag of a page that was not live when it rendered.
     *
     * A page is live from active_from up to and including active_to, so an end counts once it is
     * strictly in the past.
     *
     * @param string $since UTC
     * @param string $until UTC
     * @return int[]
     */
    public function findPagesAffectedByWindow(string $since, string $until): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), 'page_id')
            ->where('is_active = ?', 1)
            ->where(
                $connection->quoteInto('(active_from > ?', $since)
                . $connection->quoteInto(' AND active_from <= ?)', $until)
                . $connection->quoteInto(' OR (active_to >= ?', $since)
                . $connection->quoteInto(' AND active_to < ?)', $until)
            );

        $pageIds = array_map('intval', $connection->fetchCol($select));
        if ($pageIds === []) {
            return [];
        }

        $hubs = $connection->select()
            ->from($this->getTable(self::HUB_TABLE), 'hub_page_id')
            ->where('child_page_id IN (?)', $pageIds);
        $listed = $connection->select()
            ->from($this->getTable(self::HUB_TABLE), 'child_page_id')
            ->where('hub_page_id IN (?)', $pageIds);
        $related = array_map(
            'intval',
            array_merge($connection->fetchCol($hubs), $connection->fetchCol($listed))
        );

        return array_values(array_unique(array_merge($pageIds, $related)));
    }

    /**
     * @param int[] $storeIds
     */
    private function saveStoreIds(int $pageId, array $storeIds): void
    {
        if ($pageId <= 0) {
            return;
        }

        $connection = $this->getConnection();
        $table = $this->getTable(self::STORE_TABLE);

        $connection->delete($table, ['page_id = ?' => $pageId]);

        $rows = [];
        foreach (array_unique(array_map('intval', $storeIds)) as $storeId) {
            $rows[] = ['page_id' => $pageId, 'store_id' => $storeId];
        }

        if ($rows !== []) {
            $connection->insertMultiple($table, $rows);
        }

        $this->pruneStoreUrlKeys($pageId, array_column($rows, 'store_id'));
    }

    /**
     * Drops URL keys of store views the page is no longer assigned to, so they cannot feed false
     * collisions. An assignment to store 0 (all views) keeps every per view key.
     *
     * @param int[] $assignedStoreIds
     */
    private function pruneStoreUrlKeys(int $pageId, array $assignedStoreIds): void
    {
        if (in_array(0, $assignedStoreIds, true)) {
            return;
        }

        $where = ['page_id = ?' => $pageId];
        if ($assignedStoreIds !== []) {
            $where['store_id NOT IN (?)'] = $assignedStoreIds;
        }

        $this->getConnection()->delete($this->getTable(self::URL_KEY_TABLE), $where);
    }

    /**
     * @param int[] $childPageIds
     */
    private function saveHubPageIds(int $pageId, array $childPageIds): void
    {
        if ($pageId <= 0) {
            return;
        }

        $connection = $this->getConnection();
        $table = $this->getTable(self::HUB_TABLE);

        $connection->delete($table, ['hub_page_id = ?' => $pageId]);

        $rows = [];
        $position = 0;
        foreach ($childPageIds as $childPageId) {
            $childPageId = (int) $childPageId;

            // A page listing itself is filtered on the entity, and again here: this method is
            // reachable from a script that set the data directly.
            if ($childPageId <= 0 || $childPageId === $pageId) {
                continue;
            }

            $rows[] = [
                'hub_page_id' => $pageId,
                'child_page_id' => $childPageId,
                'position' => $position++,
            ];
        }

        if ($rows !== []) {
            $connection->insertMultiple($table, $rows);
        }
    }

    /**
     * @param array<int, string> $storeUrlKeys
     */
    private function saveStoreUrlKeys(int $pageId, array $storeUrlKeys): void
    {
        if ($pageId <= 0) {
            return;
        }

        $connection = $this->getConnection();
        $table = $this->getTable(self::URL_KEY_TABLE);

        $connection->delete($table, ['page_id = ?' => $pageId]);

        $assignedStoreIds = $this->lookupStoreIds($pageId);
        $keepAll = in_array(0, $assignedStoreIds, true);

        $rows = [];
        foreach ($storeUrlKeys as $storeId => $urlKey) {
            if (!$keepAll && !in_array((int) $storeId, $assignedStoreIds, true)) {
                continue;
            }

            $rows[] = ['page_id' => $pageId, 'store_id' => (int) $storeId, 'url_key' => (string) $urlKey];
        }

        if ($rows !== []) {
            $connection->insertMultiple($table, $rows);
        }
    }
}
