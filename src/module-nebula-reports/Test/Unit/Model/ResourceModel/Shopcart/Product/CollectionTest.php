<?php

declare(strict_types=1);

namespace Nebula\Reports\Test\Unit\Model\ResourceModel\Shopcart\Product;

use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Select\SelectRenderer;
use Nebula\Reports\Model\ResourceModel\Shopcart\Product\Collection;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The Products in Carts collection sorts by aliases that exist only in its prepared select.
 */
class CollectionTest extends TestCase
{
    /**
     * The count query drops the `carts` column, so an ORDER BY carts left in it is an unknown column.
     */
    public function testCountSelectCarriesNoOrder(): void
    {
        $select = new Select($this->createStub(Mysql::class), $this->createStub(SelectRenderer::class));
        $select->from(['main_table' => 'quote_item'], ['carts' => 'COUNT(main_table.item_id)'])
            ->order('carts DESC');

        $collection = $this->createPartialMock(Collection::class, ['prepareActiveCartItems']);
        $collection->method('prepareActiveCartItems')->willReturn($select);

        $count = $collection->getSelectCountSql();

        $this->assertSame([], $count->getPart(Select::ORDER));
    }

    /**
     * `orders` is filled per page after the load, so the database has no column to sort it by.
     */
    public function testOrdersIsNotAnSqlSort(): void
    {
        $collection = $this->createPartialMock(Collection::class, []);

        $collection->setOrder('orders', 'DESC');
        $collection->setOrder('carts', 'DESC');

        $orders = new ReflectionProperty($collection, '_orders');
        $this->assertSame(['carts' => 'DESC'], $orders->getValue($collection));
    }
}
