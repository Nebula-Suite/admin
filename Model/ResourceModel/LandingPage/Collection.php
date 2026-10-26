<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\ResourceModel\LandingPage;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Nebula\LandingPage\Model\LandingPage as LandingPageModel;
use Nebula\LandingPage\Model\ResourceModel\LandingPage as LandingPageResource;

/**
 * @method LandingPageModel[] getItems()
 */
class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(LandingPageModel::class, LandingPageResource::class);
    }

    /**
     * Load the store assignment, the hub relation and the per view URL keys for every item.
     *
     * Without this a page fetched through the collection carries neither while the same page
     * fetched by id carries both, so the two load paths disagree about what the entity is. Anything
     * that loaded one way and saved would then look like a deliberate change of assignment.
     *
     * One query per relation for the whole page of items, not one per item: the grid lists twenty.
     */
    protected function _afterLoad(): self
    {
        parent::_afterLoad();

        $pageIds = array_map('intval', $this->getColumnValues('page_id'));
        if ($pageIds === []) {
            return $this;
        }

        $storeIds = $this->groupByPage(
            LandingPageResource::STORE_TABLE,
            ['page_id', 'store_id'],
            'page_id',
            'store_id',
            $pageIds
        );

        $hubIds = $this->groupByPage(
            LandingPageResource::HUB_TABLE,
            ['hub_page_id', 'child_page_id'],
            'hub_page_id',
            'child_page_id',
            $pageIds,
            'position ASC'
        );

        $urlKeys = $this->storeUrlKeysByPage($pageIds);

        foreach ($this->getItems() as $item) {
            $item->setStoreIds($storeIds[(int) $item->getId()] ?? []);
            $item->setHubPageIds($hubIds[(int) $item->getId()] ?? []);
            $item->replaceStoreUrlKeyMap($urlKeys[(int) $item->getId()] ?? []);
        }

        return $this;
    }

    /**
     * @param string[] $columns
     * @param int[] $pageIds
     * @return array<int, int[]>
     */
    private function groupByPage(
        string $table,
        array $columns,
        string $keyColumn,
        string $valueColumn,
        array $pageIds,
        ?string $order = null
    ): array {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getTable($table), $columns)
            ->where($keyColumn . ' IN (?)', $pageIds);

        if ($order !== null) {
            $select->order($order);
        }

        $grouped = [];
        foreach ($connection->fetchAll($select) as $row) {
            $grouped[(int) $row[$keyColumn]][] = (int) $row[$valueColumn];
        }

        return $grouped;
    }

    /**
     * @param int[] $pageIds
     * @return array<int, array<int, string>>
     */
    private function storeUrlKeysByPage(array $pageIds): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getTable(LandingPageResource::URL_KEY_TABLE), ['page_id', 'store_id', 'url_key'])
            ->where('page_id IN (?)', $pageIds);

        $grouped = [];
        foreach ($connection->fetchAll($select) as $row) {
            $grouped[(int) $row['page_id']][(int) $row['store_id']] = (string) $row['url_key'];
        }

        return $grouped;
    }

    /**
     * Restrict to pages visible in a store view. Store 0 is the "all store views" assignment and
     * always matches.
     */
    public function addStoreFilter(int $storeId): self
    {
        $this->getSelect()->join(
            ['lp_store' => $this->getTable(LandingPageResource::STORE_TABLE)],
            'main_table.page_id = lp_store.page_id',
            []
        )->where('lp_store.store_id IN (?)', [0, $storeId])
            ->group('main_table.page_id');

        return $this;
    }

    /**
     * Only the hubs that list the given page, oldest hub first.
     */
    public function addListsPageFilter(int $pageId): self
    {
        $this->getSelect()->join(
            ['lp_hub' => $this->getTable(LandingPageResource::HUB_TABLE)],
            'main_table.page_id = lp_hub.hub_page_id',
            []
        )->where('lp_hub.child_page_id = ?', $pageId)
            ->order('main_table.page_id ASC');

        return $this;
    }

    /**
     * Only pages that are enabled and inside their campaign window at the given time.
     */
    public function addActiveFilter(string $now): self
    {
        $this->addFieldToFilter('is_active', 1)
            ->addFieldToFilter('active_from', [['null' => true], ['lteq' => $now]])
            ->addFieldToFilter('active_to', [['null' => true], ['gteq' => $now]]);

        return $this;
    }
}
