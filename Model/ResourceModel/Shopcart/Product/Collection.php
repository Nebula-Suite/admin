<?php

declare(strict_types=1);

namespace Nebula\Reports\Model\ResourceModel\Shopcart\Product;

use Magento\Framework\DB\Select;

/**
 * Nebula wrapper around the stock Products-in-Carts collection.
 *
 * The stock Grid block calls $collection->prepareActiveCartItems() in
 * _prepareCollection(). Since Nebula's generic CollectionProvider does
 * not know about that setup, we run it idempotently in _beforeLoad()
 * so the same query shape is emitted whether the grid is rendered via
 * the stock block, an export, or Nebula.
 */
class Collection extends \Magento\Reports\Model\ResourceModel\Quote\Item\Collection
{
    private bool $preparedActiveCartItems = false;

    protected function _beforeLoad(): self
    {
        if (!$this->preparedActiveCartItems) {
            $this->prepareActiveCartItems();
            $this->preparedActiveCartItems = true;
        }
        return parent::_beforeLoad();
    }

    /**
     * Drops the ORDER BY from the count query, whose columns no longer include the sort aliases.
     *
     * @return Select
     */
    public function getSelectCountSql()
    {
        return parent::getSelectCountSql()->reset(Select::ORDER);
    }

    /**
     * Ignores a sort on `orders`, which is filled per page after the load and has no column to sort by.
     *
     * @param string $field
     * @param string $direction
     * @return $this
     */
    public function setOrder($field, $direction = self::SORT_ORDER_DESC)
    {
        return $field === 'orders' ? $this : parent::setOrder($field, $direction);
    }
}
