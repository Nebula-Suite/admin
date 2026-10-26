<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\ResourceModel;

use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;

/**
 * Label persistence, including its store, customer group and product rows.
 *
 * Each relation is rewritten wholesale when the object carries it and left alone when it does not.
 * A label loaded through the collection, or touched by a mass action, carries no product list, and
 * reading that absence as an empty list would unassign every product.
 */
class Label extends AbstractDb
{
    public const STORE_TABLE = 'nebula_product_label_store';
    public const CUSTOMER_GROUP_TABLE = 'nebula_product_label_customer_group';
    public const PRODUCT_TABLE = 'nebula_product_label_product';

    protected function _construct(): void
    {
        $this->_init('nebula_product_label', LabelInterface::LABEL_ID);
    }

    /**
     * @param AbstractModel&LabelInterface $object
     */
    protected function _afterLoad(AbstractModel $object): self
    {
        $labelId = (int) $object->getId();
        if ($labelId > 0) {
            $object->setStoreIds($this->lookupIds(self::STORE_TABLE, 'store_id', $labelId));
            $object->setCustomerGroupIds($this->lookupIds(self::CUSTOMER_GROUP_TABLE, 'customer_group_id', $labelId));
            $object->setProductIds($this->lookupProductIds($labelId));
        }

        return $this;
    }

    /**
     * @param AbstractModel&LabelInterface $object
     */
    protected function _afterSave(AbstractModel $object): self
    {
        $labelId = (int) $object->getId();

        if ($object->hasData(LabelInterface::STORE_IDS)) {
            $this->replaceIds(self::STORE_TABLE, 'store_id', $labelId, $object->getStoreIds());
        }
        if ($object->hasData(LabelInterface::CUSTOMER_GROUP_IDS)) {
            $this->replaceIds(self::CUSTOMER_GROUP_TABLE, 'customer_group_id', $labelId, $object->getCustomerGroupIds());
        }
        if ($object->hasData(LabelInterface::PRODUCT_IDS)) {
            $this->replaceIds(self::PRODUCT_TABLE, 'product_id', $labelId, $object->getProductIds());
        }

        return $this;
    }

    /**
     * Products a label is assigned to by hand.
     *
     * @param int $labelId
     * @return int[]
     */
    public function lookupProductIds(int $labelId): array
    {
        return $this->lookupIds(self::PRODUCT_TABLE, 'product_id', $labelId);
    }

    /**
     * Label ids assigned by hand to each of the given products, keyed by product id.
     *
     * @param int[] $productIds
     * @param int[] $labelIds only these labels
     * @return array<int, int[]>
     */
    public function lookupLabelIdsByProduct(array $productIds, array $labelIds): array
    {
        if ($productIds === [] || $labelIds === []) {
            return [];
        }

        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getTable(self::PRODUCT_TABLE), ['product_id', 'label_id'])
            ->where('product_id IN (?)', array_map('intval', $productIds))
            ->where('label_id IN (?)', array_map('intval', $labelIds));

        $byProduct = [];
        foreach ($connection->fetchAll($select) as $row) {
            $byProduct[(int) $row['product_id']][] = (int) $row['label_id'];
        }

        return $byProduct;
    }

    /**
     * Labels whose window opened or closed in the interval (after, until], both UTC.
     *
     * @param string $after
     * @param string $until
     * @return array<int, array{label_id: int, source: string}>
     */
    public function findWindowBoundaries(string $after, string $until): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), [LabelInterface::LABEL_ID, LabelInterface::SOURCE])
            ->where('is_active = ?', 1)
            ->where(
                $connection->quoteInto('(active_from > ?', $after)
                . $connection->quoteInto(' AND active_from <= ?)', $until)
                . $connection->quoteInto(' OR (active_to > ?', $after)
                . $connection->quoteInto(' AND active_to <= ?)', $until)
            );

        return array_map(
            static fn (array $row): array => ['label_id' => (int) $row['label_id'], 'source' => (string) $row['source']],
            $connection->fetchAll($select)
        );
    }

    /**
     * @param string $table
     * @param string $column
     * @param int $labelId
     * @return int[]
     */
    private function lookupIds(string $table, string $column, int $labelId): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getTable($table), $column)
            ->where('label_id = ?', $labelId);

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * @param string $table
     * @param string $column
     * @param int $labelId
     * @param int[] $ids
     * @return void
     */
    private function replaceIds(string $table, string $column, int $labelId, array $ids): void
    {
        if ($labelId <= 0) {
            return;
        }

        $connection = $this->getConnection();
        $table = $this->getTable($table);
        $connection->delete($table, ['label_id = ?' => $labelId]);

        $rows = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $rows[] = ['label_id' => $labelId, $column => $id];
        }

        foreach (array_chunk($rows, 1000) as $chunk) {
            $connection->insertMultiple($table, $chunk);
        }
    }
}
