<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Record;

use Magento\Framework\DataObject;
use Magento\Sales\Model\ResourceModel\Order\Collection as OrderCollection;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Creditmemo\Collection as CreditmemoCollection;
use Magento\Sales\Model\ResourceModel\Order\Creditmemo\CollectionFactory as CreditmemoCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Invoice\Collection as InvoiceCollection;
use Magento\Sales\Model\ResourceModel\Order\Invoice\CollectionFactory as InvoiceCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Shipment\Collection as ShipmentCollection;
use Magento\Sales\Model\ResourceModel\Order\Shipment\CollectionFactory as ShipmentCollectionFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Model\Record\IncrementIdResolver;
use RuntimeException;

class IncrementIdResolverTest extends TestCase
{
    private const STORE = 3;

    private OrderCollectionFactory&MockObject $orderCollectionFactory;
    private InvoiceCollectionFactory&MockObject $invoiceCollectionFactory;
    private ShipmentCollectionFactory&MockObject $shipmentCollectionFactory;
    private CreditmemoCollectionFactory&MockObject $creditmemoCollectionFactory;
    private LoggerInterface&MockObject $logger;
    private IncrementIdResolver $resolver;

    protected function setUp(): void
    {
        $this->orderCollectionFactory = $this->createMock(OrderCollectionFactory::class);
        $this->invoiceCollectionFactory = $this->createMock(InvoiceCollectionFactory::class);
        $this->shipmentCollectionFactory = $this->createMock(ShipmentCollectionFactory::class);
        $this->creditmemoCollectionFactory = $this->createMock(CreditmemoCollectionFactory::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->resolver = new IncrementIdResolver(
            $this->orderCollectionFactory,
            $this->invoiceCollectionFactory,
            $this->shipmentCollectionFactory,
            $this->creditmemoCollectionFactory,
            $this->logger
        );
    }

    public function testResolvesVisibleIncrementIdToEntityIdViaTheStorePreferredPass(): void
    {
        // The order NUMBER a merchant types (increment_id) maps to the entity_id.
        // A hit under the previewed store short-circuits: create() runs ONCE.
        $this->orderCollectionFactory->expects(self::once())->method('create')
            ->willReturn($this->storePass(OrderCollection::class, '1000008605', self::STORE, 6903));

        self::assertSame(6903, $this->resolver->resolve('order', '1000008605', self::STORE));
    }

    public function testPrefersThePreviewedStoreOnACrossStoreIncrementCollision(): void
    {
        // (increment_id, store_id) is the unique key: the same increment exists
        // once per store. The store-filtered pass returning the previewed
        // store's row IS the preference — the any-store pass never runs, so the
        // colliding other-store row (a different entity_id) can never win.
        $this->orderCollectionFactory->expects(self::once())->method('create')
            ->willReturn($this->storePass(OrderCollection::class, '1000000001', self::STORE, 501));

        self::assertSame(501, $this->resolver->resolve('order', '1000000001', self::STORE));
    }

    public function testStoreMissFallsBackToAnyStoreNewestEntityFirst(): void
    {
        // No row under the previewed store → the second pass drops the store
        // filter, ordered entity_id DESC (asserted in anyStorePass) so a multi-
        // store collision resolves deterministically to the newest record.
        $this->orderCollectionFactory->expects(self::exactly(2))->method('create')
            ->willReturnOnConsecutiveCalls(
                $this->storePass(OrderCollection::class, '1000000002', self::STORE, 0),
                $this->anyStorePass(OrderCollection::class, '1000000002', 7001)
            );

        self::assertSame(7001, $this->resolver->resolve('order', '1000000002', self::STORE));
    }

    public function testFallsBackToNumericEntityIdWhenNoIncrementMatch(): void
    {
        // A power user may paste the entity_id itself; no increment match in
        // either pass → use the canonical numeric input as the entity_id.
        $this->orderCollectionFactory->method('create')
            ->willReturnOnConsecutiveCalls(
                $this->storePass(OrderCollection::class, '6903', self::STORE, 0),
                $this->anyStorePass(OrderCollection::class, '6903', 0)
            );

        self::assertSame(6903, $this->resolver->resolve('order', '6903', self::STORE));
    }

    public function testZeroPaddedIncrementMissReturnsZeroNeverTheTruncatedEntityId(): void
    {
        // "000000124" is an increment_id shape, not a canonical entity id. When
        // it misses, silently loading entity 124 would preview a RANDOM record —
        // the strict string round-trip guard returns 0 instead.
        $this->orderCollectionFactory->method('create')
            ->willReturnOnConsecutiveCalls(
                $this->storePass(OrderCollection::class, '000000124', self::STORE, 0),
                $this->anyStorePass(OrderCollection::class, '000000124', 0)
            );

        self::assertSame(0, $this->resolver->resolve('order', '000000124', self::STORE));
    }

    public function testReturnsZeroForUnmatchedNonNumericInput(): void
    {
        $this->orderCollectionFactory->method('create')
            ->willReturnOnConsecutiveCalls(
                $this->storePass(OrderCollection::class, 'NOPE', self::STORE, 0),
                $this->anyStorePass(OrderCollection::class, 'NOPE', 0)
            );

        self::assertSame(0, $this->resolver->resolve('order', 'NOPE', self::STORE));
    }

    public function testEmptyInputReturnsZeroWithoutTouchingTheDb(): void
    {
        $this->orderCollectionFactory->expects(self::never())->method('create');

        self::assertSame(0, $this->resolver->resolve('order', '   ', self::STORE));
    }

    public function testUnknownEntityTypeSkipsLookupButKeepsNumericFallback(): void
    {
        $this->orderCollectionFactory->expects(self::never())->method('create');

        self::assertSame(42, $this->resolver->resolve('giftcard', '42', self::STORE));
        self::assertSame(0, $this->resolver->resolve('giftcard', 'abc', self::STORE));
    }

    public function testEachEntityTypeUsesItsOwnCollection(): void
    {
        $this->invoiceCollectionFactory->method('create')
            ->willReturn($this->storePass(InvoiceCollection::class, 'INV-1', self::STORE, 11));
        $this->shipmentCollectionFactory->method('create')
            ->willReturn($this->storePass(ShipmentCollection::class, 'SHP-1', self::STORE, 22));
        $this->creditmemoCollectionFactory->method('create')
            ->willReturn($this->storePass(CreditmemoCollection::class, 'CM-1', self::STORE, 33));
        $this->orderCollectionFactory->expects(self::never())->method('create');

        self::assertSame(11, $this->resolver->resolve('invoice', 'INV-1', self::STORE));
        self::assertSame(22, $this->resolver->resolve('shipment', 'SHP-1', self::STORE));
        self::assertSame(33, $this->resolver->resolve('creditmemo', 'CM-1', self::STORE));
    }

    public function testCollectionFailureIsLoggedAsAWarningAndReturnsZero(): void
    {
        // A DB error must not masquerade as a silent "record not found".
        $this->orderCollectionFactory->method('create')
            ->willThrowException(new RuntimeException('connection gone'));
        $this->logger->expects(self::once())->method('warning')
            ->with(
                self::stringContains('increment_id lookup failed'),
                self::callback(
                    static fn (array $context): bool => ($context['entityType'] ?? null) === 'order'
                        && ($context['recordId'] ?? null) === 'ORD-9'
                        && str_contains((string) ($context['exception'] ?? ''), 'connection gone')
                )
            );

        self::assertSame(0, $this->resolver->resolve('order', 'ORD-9', self::STORE));
    }

    /**
     * A collection mock for the STORE-PREFERRED pass: asserts BOTH the
     * `increment_id` = $query and `store_id` = $storeId filters land, page
     * size 1, and returns a first item whose id is $foundId (0 = no match).
     *
     * @param class-string $collectionClass
     */
    private function storePass(string $collectionClass, string $query, int $storeId, int $foundId): MockObject
    {
        $collection = $this->getMockBuilder($collectionClass)
            ->disableOriginalConstructor()
            ->onlyMethods(['addFieldToFilter', 'setPageSize', 'getFirstItem'])
            ->getMock();
        $collection->expects(self::exactly(2))
            ->method('addFieldToFilter')
            ->willReturnCallback(static function (string $field, mixed $value) use ($collection, $query, $storeId) {
                match ($field) {
                    'increment_id' => self::assertSame($query, $value),
                    'store_id' => self::assertSame($storeId, $value),
                    default => self::fail('unexpected filter field: ' . $field),
                };

                return $collection;
            });
        $collection->expects(self::once())->method('setPageSize')->with(1)->willReturnSelf();
        $collection->method('getFirstItem')->willReturn(new DataObject($foundId > 0 ? ['id' => $foundId] : []));

        return $collection;
    }

    /**
     * A collection mock for the ANY-STORE fallback pass: asserts the single
     * `increment_id` filter (NO store filter) and the deterministic
     * `entity_id DESC` order, page size 1, first-item id $foundId.
     *
     * @param class-string $collectionClass
     */
    private function anyStorePass(string $collectionClass, string $query, int $foundId): MockObject
    {
        $collection = $this->getMockBuilder($collectionClass)
            ->disableOriginalConstructor()
            ->onlyMethods(['addFieldToFilter', 'setOrder', 'setPageSize', 'getFirstItem'])
            ->getMock();
        $collection->expects(self::once())
            ->method('addFieldToFilter')
            ->with('increment_id', $query)
            ->willReturnSelf();
        $collection->expects(self::once())
            ->method('setOrder')
            ->with('entity_id', 'DESC')
            ->willReturnSelf();
        $collection->expects(self::once())->method('setPageSize')->with(1)->willReturnSelf();
        $collection->method('getFirstItem')->willReturn(new DataObject($foundId > 0 ? ['id' => $foundId] : []));

        return $collection;
    }
}
