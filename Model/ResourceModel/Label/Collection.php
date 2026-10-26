<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\ResourceModel\Label;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Nebula\ProductLabel\Model\Label as LabelModel;
use Nebula\ProductLabel\Model\ResourceModel\Label as LabelResource;

/**
 * Items carry their store views and customer groups, one query per relation for the whole page.
 * They do not carry their products: a label can be assigned to thousands, and nothing that lists
 * labels needs them. A save of a collection item therefore leaves the product rows alone.
 *
 * @method LabelModel[] getItems()
 */
class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(LabelModel::class, LabelResource::class);
    }

    protected function _afterLoad(): self
    {
        parent::_afterLoad();

        $labelIds = array_map('intval', $this->getColumnValues('label_id'));
        if ($labelIds === []) {
            return $this;
        }

        $storeIds = $this->groupByLabel(LabelResource::STORE_TABLE, 'store_id', $labelIds);
        $groupIds = $this->groupByLabel(LabelResource::CUSTOMER_GROUP_TABLE, 'customer_group_id', $labelIds);

        foreach ($this->getItems() as $item) {
            $item->setStoreIds($storeIds[(int) $item->getId()] ?? []);
            $item->setCustomerGroupIds($groupIds[(int) $item->getId()] ?? []);
        }

        return $this;
    }

    /**
     * @param string $table
     * @param string $column
     * @param int[] $labelIds
     * @return array<int, int[]>
     */
    private function groupByLabel(string $table, string $column, array $labelIds): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getTable($table), ['label_id', $column])
            ->where('label_id IN (?)', $labelIds);

        $grouped = [];
        foreach ($connection->fetchAll($select) as $row) {
            $grouped[(int) $row['label_id']][] = (int) $row[$column];
        }

        return $grouped;
    }
}
