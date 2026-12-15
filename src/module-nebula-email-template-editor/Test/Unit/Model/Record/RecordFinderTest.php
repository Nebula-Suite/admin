<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Record;

use ArrayIterator;
use Magento\Customer\Model\ResourceModel\Customer\Collection as CustomerCollection;
use Magento\Customer\Model\ResourceModel\Customer\CollectionFactory as CustomerCollectionFactory;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Select;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Sales\Model\ResourceModel\Order\Collection as OrderCollection;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Creditmemo\Collection as CreditmemoCollection;
use Magento\Sales\Model\ResourceModel\Order\Creditmemo\CollectionFactory as CreditmemoCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Invoice\Collection as InvoiceCollection;
use Magento\Sales\Model\ResourceModel\Order\Invoice\CollectionFactory as InvoiceCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Shipment\Collection as ShipmentCollection;
use Magento\Sales\Model\ResourceModel\Order\Shipment\CollectionFactory as ShipmentCollectionFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\EmailTemplateEditor\Model\Record\RecordFinder;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class RecordFinderTest extends TestCase
{
    private OrderCollectionFactory&Stub $orderFactory;
    private InvoiceCollectionFactory&Stub $invoiceFactory;
    private ShipmentCollectionFactory&Stub $shipmentFactory;
    private CreditmemoCollectionFactory&Stub $creditmemoFactory;
    private CustomerCollectionFactory&Stub $customerFactory;
    private RecordFinder $finder;

    /** @var array<int, array{0: string, 1: mixed}> every where() the select received */
    private array $wheres = [];

    /** @var array<int, array<string, string>> every joinLeft() column list */
    private array $joins = [];

    protected function setUp(): void
    {
        $this->orderFactory = $this->createStub(OrderCollectionFactory::class);
        $this->invoiceFactory = $this->createStub(InvoiceCollectionFactory::class);
        $this->shipmentFactory = $this->createStub(ShipmentCollectionFactory::class);
        $this->creditmemoFactory = $this->createStub(CreditmemoCollectionFactory::class);
        $this->customerFactory = $this->createStub(CustomerCollectionFactory::class);

        $orderConfig = $this->createStub(OrderConfig::class);
        $orderConfig->method('getStatuses')->willReturn(['pending' => 'Pending', 'complete' => 'Complete']);

        $store = $this->createStub(StoreInterface::class);
        $store->method('getName')->willReturn('Default Store View');
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $storeManager->method('getStores')->willReturn([$store]);

        $price = $this->createStub(PriceCurrencyInterface::class);
        $price->method('format')->willReturnCallback(
            static fn ($amount, $container, $precision, $scope, $currency): string
                => $currency . ' ' . number_format((float) $amount, 2)
        );

        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('formatDateTime')->willReturn('Nov 21, 2026');

        $this->finder = new RecordFinder(
            $this->orderFactory,
            $this->invoiceFactory,
            $this->shipmentFactory,
            $this->creditmemoFactory,
            $this->customerFactory,
            $orderConfig,
            $storeManager,
            $price,
            $timezone
        );
    }

    public function testOrderSearchMatchesNumberNameAndEmailAndReturnsTheRowColumns(): void
    {
        $this->orderFactory->method('create')->willReturn($this->salesCollection(OrderCollection::class, [[
            'entity_id' => 196,
            'increment_id' => '000000196',
            'customer_firstname' => 'Emma',
            'customer_lastname' => 'de Vries',
            'customer_email' => 'emma@example.com',
            'customer_is_guest' => 0,
            'created_at' => '2026-11-21 10:00:00',
            'store_id' => 1,
            'status' => 'pending',
            'state' => 'new',
            'grand_total' => '84.5',
            'order_currency_code' => 'EUR',
        ]], 37));

        $found = $this->finder->find('order', 'emma@example.com');

        self::assertSame(37, $found['total']);
        self::assertSame([
            'id' => '196',
            'label' => '000000196',
            'number' => '000000196',
            'customer' => 'Emma de Vries',
            'email' => 'emma@example.com',
            'guest' => false,
            'date' => 'Nov 21, 2026',
            'store' => 'Default Store View',
            'status' => 'pending',
            'status_label' => 'Pending',
            'tone' => 'warning',
            'total' => 'EUR 84.50',
        ], $found['items'][0]);

        [$condition, $value] = $this->wheres[0];
        self::assertStringContainsString('main_table.increment_id LIKE ?', $condition);
        self::assertStringContainsString('main_table.customer_email LIKE ?', $condition);
        self::assertStringContainsString('main_table.customer_firstname LIKE ?', $condition);
        self::assertStringContainsString('main_table.customer_lastname LIKE ?', $condition);
        self::assertStringContainsString('CONCAT_WS', $condition);
        self::assertSame('%emma@example.com%', $value);
    }

    public function testLikeWildcardsInTheQueryAreEscaped(): void
    {
        $this->orderFactory->method('create')->willReturn($this->salesCollection(OrderCollection::class, [], 0));

        $this->finder->search('order', '50%_off');

        self::assertSame('%50\\%\\_off%', $this->wheres[0][1]);
    }

    public function testStoreAndStatusFiltersNarrowTheOrderSearch(): void
    {
        $this->orderFactory->method('create')->willReturn($this->salesCollection(OrderCollection::class, [], 0));

        $this->finder->search('order', '', RecordFinder::LIMIT, 3, 'complete');

        self::assertSame([
            ['main_table.store_id = ?', 3],
            ['main_table.status = ?', 'complete'],
        ], $this->wheres);
    }

    public function testNoFilterAndNoQueryAddNoCondition(): void
    {
        $this->orderFactory->method('create')->willReturn($this->salesCollection(OrderCollection::class, [], 0));

        $this->finder->search('order', '   ');

        self::assertSame([], $this->wheres);
    }

    public function testSuggestionsOfferOneOrderPerEdgeCase(): void
    {
        $this->orderFactory->method('create')->willReturnCallback(
            fn () => $this->salesCollection(OrderCollection::class, [['entity_id' => 7, 'increment_id' => '000000007']], 1)
        );

        $suggestions = $this->finder->suggestions('order', 3);

        self::assertSame(['guest', 'discount', 'items'], array_column($suggestions, 'key'));
        self::assertSame('7', $suggestions[0]['row']['id']);
        self::assertContains(['main_table.customer_is_guest = 1', null], $this->wheres);
        self::assertContains(['main_table.discount_amount <> 0', null], $this->wheres);
        self::assertContains(['main_table.total_item_count > 1', null], $this->wheres);
    }

    public function testSuggestionsBoundTheScanToRecentOrdersWithASignedCast(): void
    {
        $this->orderFactory->method('create')->willReturnCallback(
            fn () => $this->salesCollection(OrderCollection::class, [], 0)
        );

        $this->finder->suggestions('order', 3);

        $recent = array_values(array_filter(
            array_column($this->wheres, 0),
            static fn ($condition): bool => str_contains((string) $condition, 'entity_id > (SELECT')
        ));
        self::assertNotEmpty($recent);
        self::assertStringContainsString('CAST(MAX(entity_id) AS SIGNED) - ', $recent[0]);
    }

    public function testSuggestionsFilterOnTheJoinedOrderForDocuments(): void
    {
        $this->invoiceFactory->method('create')->willReturnCallback(
            fn () => $this->salesCollection(InvoiceCollection::class, [], 0)
        );

        self::assertSame([], $this->finder->suggestions('invoice'));
        self::assertContains(['o.customer_is_guest = 1', null], $this->wheres);
    }

    public function testSuggestionsAreEmptyForCustomers(): void
    {
        self::assertSame([], $this->finder->suggestions('customer_account_new'));
    }

    /**
     * @param class-string<InvoiceCollection|ShipmentCollection|CreditmemoCollection> $collectionClass
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('documentTypes')]
    public function testDocumentsJoinTheirOrderForCustomerEmailAndStatus(
        string $entityType,
        string $collectionClass,
        bool $totalFromOrder
    ): void {
        $collection = $this->salesCollection($collectionClass, [[
            'entity_id' => 12,
            'increment_id' => '000000012',
            'customer_firstname' => 'Lars',
            'customer_lastname' => 'Jansen',
            'customer_email' => 'lars@example.net',
            'customer_is_guest' => 1,
            'created_at' => '2026-11-20 08:00:00',
            'store_id' => 1,
            'status' => 'complete',
            'state' => 'complete',
            'grand_total' => '212',
            'order_currency_code' => 'EUR',
        ]], 1);
        match ($entityType) {
            'invoice' => $this->invoiceFactory->method('create')->willReturn($collection),
            'shipment' => $this->shipmentFactory->method('create')->willReturn($collection),
            default => $this->creditmemoFactory->method('create')->willReturn($collection),
        };

        $row = $this->finder->search($entityType, 'lars@example.net', RecordFinder::LIMIT, 1, 'complete')[0];

        self::assertSame('000000012', $row['label']);
        self::assertSame('12', $row['id']);
        self::assertTrue($row['guest']);
        self::assertSame('ok', $row['tone']);
        self::assertSame('Complete', $row['status_label']);

        self::assertSame('o.customer_email', $this->joins[0]['customer_email']);
        self::assertSame('o.status', $this->joins[0]['status']);
        self::assertSame($totalFromOrder, isset($this->joins[0]['grand_total']));

        self::assertStringContainsString('o.customer_email LIKE ?', $this->wheres[0][0]);
        self::assertStringContainsString('o.increment_id LIKE ?', $this->wheres[0][0]);
        self::assertStringContainsString('main_table.increment_id LIKE ?', $this->wheres[0][0]);
        self::assertSame(['main_table.store_id = ?', 1], $this->wheres[1]);
        self::assertSame(['o.status = ?', 'complete'], $this->wheres[2]);
    }

    /** @return array<string, array{0: string, 1: class-string, 2: bool}> */
    public static function documentTypes(): array
    {
        return [
            'invoice' => ['invoice', InvoiceCollection::class, false],
            'shipment' => ['shipment', ShipmentCollection::class, true],
            'credit memo' => ['creditmemo', CreditmemoCollection::class, false],
        ];
    }

    public function testCustomersKeepTheirNameAndEmailSearchAndLabel(): void
    {
        $collection = $this->createMock(CustomerCollection::class);
        $collection->expects(self::once())->method('addAttributeToFilter')->with([
            ['attribute' => 'email', 'like' => '%cian%'],
            ['attribute' => 'firstname', 'like' => '%cian%'],
            ['attribute' => 'lastname', 'like' => '%cian%'],
        ])->willReturnSelf();
        $collection->method('getIterator')->willReturn(new ArrayIterator([
            new DataObject([
                'id' => 2,
                'firstname' => 'Cian',
                'lastname' => 'Cullen',
                'email' => 'cian@example.com',
                'created_at' => '2026-11-01 00:00:00',
                'store_id' => 1,
            ]),
        ]));
        $collection->method('getSize')->willReturn(1);
        $this->customerFactory->method('create')->willReturn($collection);

        $row = $this->finder->search('customer_account_new', 'cian')[0];

        self::assertSame('2', $row['id']);
        self::assertSame('Cian Cullen <cian@example.com>', $row['label']);
        self::assertSame('', $row['number']);
        self::assertSame('Cian Cullen', $row['customer']);
    }

    public function testFiltersOfferStoresAndOrderStatusesForSalesTypesOnly(): void
    {
        self::assertSame([
            'stores' => [['value' => '1', 'label' => 'Default Store View']],
            'statuses' => [['value' => 'pending', 'label' => 'Pending'], ['value' => 'complete', 'label' => 'Complete']],
        ], $this->finder->filters('invoice'));
        self::assertSame(['stores' => [], 'statuses' => []], $this->finder->filters('customer_password_reset'));
    }

    public function testAnUnknownEntityTypeFindsNothing(): void
    {
        self::assertSame(['items' => [], 'total' => 0], $this->finder->find('wishlist', 'x'));
    }

    /**
     * A sales collection whose select records its where() and joinLeft() calls.
     *
     * @template T of object
     * @param class-string<T> $class
     * @param array<int, array<string, mixed>> $rows
     * @return T&Stub
     */
    private function salesCollection(string $class, array $rows, int $size): Stub
    {
        $select = $this->createStub(Select::class);
        $select->method('where')->willReturnCallback(function (string $cond, mixed $value = null) use ($select) {
            $this->wheres[] = [$cond, $value];
            return $select;
        });
        $select->method('joinLeft')->willReturnCallback(function ($name, $cond, $cols) use ($select) {
            $this->joins[] = $cols;
            return $select;
        });
        $select->method('order')->willReturnSelf();

        $collection = $this->createStub($class);
        $collection->method('getSelect')->willReturn($select);
        $collection->method('getTable')->willReturnArgument(0);
        $collection->method('getIterator')->willReturn(
            new ArrayIterator(array_map(static fn (array $row): DataObject => new DataObject($row), $rows))
        );
        $collection->method('getSize')->willReturn($size);

        return $collection;
    }
}
