<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Collection as OrderCollection;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Nebula\Theme\Model\Selection\InvoiceSource;
use Nebula\Theme\Model\Selection\OrderSource;
use PHPUnit\Framework\TestCase;

/**
 * The Cmd-K jump asks for an order or an invoice by its increment id. That lookup is an equality,
 * padding included, where the search beside it is a LIKE on the tail someone was read.
 */
class IncrementIdJumpTest extends TestCase
{
    public function testAnOrderIncrementIdIsAnExactMatch(): void
    {
        $order = $this->createStub(Order::class);
        $order->method('getId')->willReturn('12');
        $order->method('getIncrementId')->willReturn('000000012');

        $collection = $this->createMock(OrderCollection::class);
        $collection->expects(self::once())
            ->method('addFieldToFilter')
            ->with('increment_id', '000000012')
            ->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([$order]));
        $factory = $this->createStub(OrderCollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $urlBuilder = $this->createMock(UrlInterface::class);
        $urlBuilder->expects(self::once())
            ->method('getUrl')
            ->with('sales/order/view', ['order_id' => 12])
            ->willReturn('/admin/sales/order/view/order_id/12/key/fresh/');

        $row = (new OrderSource($factory, $urlBuilder))->findByNumber('000000012')[0];

        self::assertSame(12, $row['id']);
        self::assertSame('/admin/sales/order/view/order_id/12/key/fresh/', $row['url']);
    }

    public function testAnInvoiceIncrementIdIsAnExactMatchOnTheDocumentNumber(): void
    {
        $collection = $this->createMock(AbstractDb::class);
        $collection->expects(self::once())
            ->method('addFieldToFilter')
            ->with('increment_id', '000000007')
            ->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([
            new DataObject(['entity_id' => 3, 'increment_id' => '000000007', 'order_increment_id' => '000000012']),
        ]));

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturn($collection);

        $urlBuilder = $this->createMock(UrlInterface::class);
        $urlBuilder->expects(self::once())
            ->method('getUrl')
            ->with('sales/invoice/view', ['invoice_id' => 3])
            ->willReturn('/admin/sales/invoice/view/invoice_id/3/');

        $source = new InvoiceSource($objectManager, $urlBuilder, $this->createStub(PriceCurrencyInterface::class));
        $row = $source->findByNumber('000000007')[0];

        self::assertSame(3, $row['id']);
        self::assertSame('#000000007', $row['label']);
    }
}
