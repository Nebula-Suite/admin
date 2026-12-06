<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Record;

use IntlDateFormatter;
use Magento\Customer\Model\ResourceModel\Customer\Collection as CustomerCollection;
use Magento\Customer\Model\ResourceModel\Customer\CollectionFactory as CustomerCollectionFactory;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DataObject;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Creditmemo\CollectionFactory as CreditmemoCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Invoice\CollectionFactory as InvoiceCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Shipment\CollectionFactory as ShipmentCollectionFactory;
use Magento\Store\Model\StoreManagerInterface;
use Throwable;

/**
 * Read-only, capped record lookup per supported entity type — the single place
 * the module finds records for the "load from record" picker
 * (Controller\Adminhtml\Record\Search), which the editor and the Pro block
 * builder share.
 *
 * Entity types are the aliases registered in VarBuilderRegistry (etc/di.xml).
 *
 * Every row carries enough to tell records apart: number, customer name and email, date, store
 * view, status and total. Orders hold all of it on `sales_order`; invoices, shipments and credit
 * memos join their order for the customer and the status, so the status shown and filtered on is
 * always the ORDER status. A shipment has no total of its own and shows its order's.
 *
 * @phpstan-type RecordRow array{
 *     id: string, label: string, number: string, customer: string, email: string, guest: bool,
 *     date: string, store: string, status: string, status_label: string, tone: string, total: string
 * }
 */
class RecordFinder
{
    /** Default ceiling on results returned to the picker. */
    public const LIMIT = 20;

    /** Order state => the chip tone the picker colours the status with. */
    private const STATE_TONES = [
        Order::STATE_NEW => 'warning',
        Order::STATE_PENDING_PAYMENT => 'warning',
        Order::STATE_PAYMENT_REVIEW => 'warning',
        Order::STATE_HOLDED => 'warning',
        Order::STATE_PROCESSING => 'info',
        Order::STATE_COMPLETE => 'ok',
        Order::STATE_CANCELED => 'muted',
        Order::STATE_CLOSED => 'muted',
    ];

    private const SALES_TYPES = ['order', 'invoice', 'shipment', 'creditmemo'];

    /**
     * The edge cases worth testing a template against. `where` and `order` take the alias of the
     * table that holds the order columns (`main_table` on orders, `o` on the joined documents).
     */
    private const SUGGESTION_RULES = [
        'guest' => ['where' => '%s.customer_is_guest = 1', 'order' => '%s.created_at DESC'],
        'discount' => ['where' => '%s.discount_amount <> 0', 'order' => '%s.created_at DESC'],
        'items' => ['where' => '%s.total_item_count > 1', 'order' => '%s.total_item_count DESC'],
    ];

    /**
     * Suggestions look only at the newest orders. The columns they filter on are not indexed, so
     * the primary key bounds the scan to a few hundred rows however large sales_order grows. The
     * maximum is cast because entity_id is unsigned, and a shop with fewer orders than the window
     * would otherwise fail the subtraction.
     */
    private const SUGGESTION_WINDOW = 500;

    /** @var array<string, string>|null */
    private ?array $statusLabels = null;

    /** @var array<int, string> */
    private array $storeNames = [];

    public function __construct(
        private readonly OrderCollectionFactory $orderCollectionFactory,
        private readonly InvoiceCollectionFactory $invoiceCollectionFactory,
        private readonly ShipmentCollectionFactory $shipmentCollectionFactory,
        private readonly CreditmemoCollectionFactory $creditmemoCollectionFactory,
        private readonly CustomerCollectionFactory $customerCollectionFactory,
        private readonly OrderConfig $orderConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * The matching rows, newest first.
     *
     * @param string $entityType one of the VarBuilderRegistry aliases
     * @param string $query      matched against number, customer name and email
     * @param int    $limit      row ceiling
     * @param int    $storeId    0 for every store view
     * @param string $status     an order status code, '' for any
     * @return array<int, RecordRow>
     */
    public function search(
        string $entityType,
        string $query,
        int $limit = self::LIMIT,
        int $storeId = 0,
        string $status = ''
    ): array {
        return $this->find($entityType, $query, $limit, $storeId, $status)['items'];
    }

    /**
     * {@see search()} plus how many records match in all, for the picker's "20 of N".
     *
     * @return array{items: array<int, RecordRow>, total: int}
     */
    public function find(
        string $entityType,
        string $query,
        int $limit = self::LIMIT,
        int $storeId = 0,
        string $status = '',
        ?string $suggestion = null
    ): array {
        $query = trim($query);
        $rule = self::SUGGESTION_RULES[$suggestion ?? ''] ?? null;

        return match ($entityType) {
            'order' => $this->searchOrders($query, $limit, $storeId, $status, $rule),
            'invoice' => $this->searchDocuments(
                $this->invoiceCollectionFactory->create(),
                $query,
                $limit,
                $storeId,
                $status,
                false,
                $rule
            ),
            'shipment' => $this->searchDocuments(
                $this->shipmentCollectionFactory->create(),
                $query,
                $limit,
                $storeId,
                $status,
                true,
                $rule
            ),
            'creditmemo' => $this->searchDocuments(
                $this->creditmemoCollectionFactory->create(),
                $query,
                $limit,
                $storeId,
                $status,
                false,
                $rule
            ),
            'customer_account_new', 'customer_password_reset' => $this->searchCustomers($query, $limit),
            default => ['items' => [], 'total' => 0],
        };
    }

    /**
     * One record per edge case (a guest, a discount, many items) for the picker to offer before
     * anyone types. A case no record matches is left out, and so is every type but the sales ones.
     *
     * @param string $entityType one of the VarBuilderRegistry aliases
     * @param int    $storeId    0 for every store view
     * @return array<int, array{key: string, label: string, row: RecordRow}>
     */
    public function suggestions(string $entityType, int $storeId = 0): array
    {
        if (!in_array($entityType, self::SALES_TYPES, true)) {
            return [];
        }

        $labels = [
            'guest' => (string) __('Guest checkout'),
            'discount' => (string) __('With a discount'),
            'items' => (string) __('Many items'),
        ];

        $suggestions = [];
        foreach (array_keys(self::SUGGESTION_RULES) as $key) {
            $row = $this->find($entityType, '', 1, $storeId, '', $key)['items'][0] ?? null;
            if ($row !== null) {
                $suggestions[] = ['key' => $key, 'label' => $labels[$key], 'row' => $row];
            }
        }

        return $suggestions;
    }

    /**
     * The filter choices the picker offers for an entity type. Customers have neither filter.
     *
     * @return array{
     *     stores: array<int, array{value: string, label: string}>,
     *     statuses: array<int, array{value: string, label: string}>
     * }
     */
    public function filters(string $entityType): array
    {
        if (!in_array($entityType, self::SALES_TYPES, true)) {
            return ['stores' => [], 'statuses' => []];
        }

        $stores = [];
        foreach ($this->storeManager->getStores() as $store) {
            $stores[] = ['value' => (string) $store->getId(), 'label' => (string) $store->getName()];
        }

        $statuses = [];
        foreach ($this->statusLabels() as $code => $label) {
            $statuses[] = ['value' => $code, 'label' => $label];
        }

        return ['stores' => $stores, 'statuses' => $statuses];
    }

    /**
     * @param array{where: string, order: string}|null $rule
     * @return array{items: array<int, RecordRow>, total: int}
     */
    private function searchOrders(string $query, int $limit, int $storeId, string $status, ?array $rule): array
    {
        $collection = $this->orderCollectionFactory->create();
        $select = $collection->getSelect();

        if ($query !== '') {
            $select->where($this->matchCondition(['main_table.increment_id'], 'main_table'), $this->like($query));
        }
        if ($storeId > 0) {
            $select->where('main_table.store_id = ?', $storeId);
        }
        if ($status !== '') {
            $select->where('main_table.status = ?', $status);
        }
        if ($rule !== null) {
            $select->where(sprintf($rule['where'], 'main_table'));
            $select->where($this->recentOrders('main_table', $collection->getTable('sales_order')));
        }

        return $this->page($collection, $limit, $rule === null ? null : sprintf($rule['order'], 'main_table'));
    }

    /**
     * Invoices, shipments and credit memos: the document's own number, store and date, the
     * order's customer and status.
     *
     * @param array{where: string, order: string}|null $rule
     * @return array{items: array<int, RecordRow>, total: int}
     */
    private function searchDocuments(
        AbstractDb $collection,
        string $query,
        int $limit,
        int $storeId,
        string $status,
        bool $totalFromOrder,
        ?array $rule
    ): array {
        $orderColumns = [
            'order_increment_id' => 'o.increment_id',
            'customer_firstname' => 'o.customer_firstname',
            'customer_lastname' => 'o.customer_lastname',
            'customer_email' => 'o.customer_email',
            'customer_is_guest' => 'o.customer_is_guest',
            'status' => 'o.status',
            'state' => 'o.state',
        ];
        if ($totalFromOrder) {
            $orderColumns['grand_total'] = 'o.grand_total';
            $orderColumns['order_currency_code'] = 'o.order_currency_code';
        }

        $select = $collection->getSelect();
        $select->joinLeft(
            ['o' => $collection->getTable('sales_order')],
            'o.entity_id = main_table.order_id',
            $orderColumns
        );

        if ($query !== '') {
            $select->where(
                $this->matchCondition(['main_table.increment_id', 'o.increment_id'], 'o'),
                $this->like($query)
            );
        }
        if ($storeId > 0) {
            $select->where('main_table.store_id = ?', $storeId);
        }
        if ($status !== '') {
            $select->where('o.status = ?', $status);
        }
        if ($rule !== null) {
            $select->where(sprintf($rule['where'], 'o'));
            $select->where($this->recentOrders('o', $collection->getTable('sales_order')));
        }

        return $this->page($collection, $limit, $rule === null ? null : sprintf($rule['order'], 'o'));
    }

    /**
     * One OR group over the number columns and the customer columns of `$customerTable`. Every
     * `?` is bound to the same LIKE pattern.
     *
     * @param array<int, string> $numberColumns
     */
    private function matchCondition(array $numberColumns, string $customerTable): string
    {
        $columns = array_merge($numberColumns, [
            $customerTable . '.customer_email',
            $customerTable . '.customer_firstname',
            $customerTable . '.customer_lastname',
            "CONCAT_WS(' ', {$customerTable}.customer_firstname, {$customerTable}.customer_lastname)",
        ]);

        return '(' . implode(' OR ', array_map(static fn (string $c): string => $c . ' LIKE ?', $columns)) . ')';
    }

    private function recentOrders(string $alias, string $orderTable): string
    {
        return sprintf(
            '%s.entity_id > (SELECT CAST(MAX(entity_id) AS SIGNED) - %d FROM %s)',
            $alias,
            self::SUGGESTION_WINDOW,
            $orderTable
        );
    }

    private function like(string $query): string
    {
        return '%' . addcslashes($query, '\\%_') . '%';
    }

    /**
     * @return array{items: array<int, RecordRow>, total: int}
     */
    private function page(AbstractDb $collection, int $limit, ?string $order = null): array
    {
        if ($order !== null) {
            $collection->getSelect()->order($order);
        }
        // Qualified, because a joined order has a created_at too.
        $collection->getSelect()->order('main_table.created_at DESC');
        $collection->setPageSize($limit);
        $collection->setCurPage(1);

        $items = [];
        foreach ($collection as $record) {
            $items[] = $this->salesRow($record);
        }

        return ['items' => $items, 'total' => max(count($items), (int) $collection->getSize())];
    }

    /**
     * @return RecordRow
     */
    private function salesRow(DataObject $record): array
    {
        $number = (string) $record->getData('increment_id');
        $name = trim(
            (string) $record->getData('customer_firstname') . ' ' . (string) $record->getData('customer_lastname')
        );
        $status = (string) $record->getData('status');
        $state = (string) $record->getData('state');

        return [
            'id' => (string) $record->getData('entity_id'),
            'label' => $number,
            'number' => $number,
            'customer' => $name,
            'email' => (string) $record->getData('customer_email'),
            'guest' => (bool) $record->getData('customer_is_guest'),
            'date' => $this->date($record->getData('created_at')),
            'store' => $this->storeName((int) $record->getData('store_id')),
            'status' => $status,
            'status_label' => $this->statusLabels()[$status] ?? $status,
            'tone' => self::STATE_TONES[$state] ?? 'muted',
            'total' => $this->money($record->getData('grand_total'), $record->getData('order_currency_code')),
        ];
    }

    /**
     * Customers keep their name and email search and their "Name <email>" label.
     *
     * @return array{items: array<int, RecordRow>, total: int}
     */
    private function searchCustomers(string $query, int $limit): array
    {
        /** @var CustomerCollection $collection */
        $collection = $this->customerCollectionFactory->create();
        $collection->addAttributeToSelect(['email', 'firstname', 'lastname', 'created_at', 'store_id']);

        if ($query !== '') {
            $collection->addAttributeToFilter([
                ['attribute' => 'email', 'like' => '%' . $query . '%'],
                ['attribute' => 'firstname', 'like' => '%' . $query . '%'],
                ['attribute' => 'lastname', 'like' => '%' . $query . '%'],
            ]);
        }
        $collection->addAttributeToSort('entity_id', 'DESC');
        $collection->setPageSize($limit);
        $collection->setCurPage(1);

        $items = [];
        foreach ($collection as $customer) {
            $name = trim((string) $customer->getData('firstname') . ' ' . (string) $customer->getData('lastname'));
            $email = (string) $customer->getData('email');
            $items[] = [
                'id' => (string) $customer->getId(),
                'label' => $name !== '' ? $name . ' <' . $email . '>' : $email,
                'number' => '',
                'customer' => $name,
                'email' => $email,
                'guest' => false,
                'date' => $this->date($customer->getData('created_at')),
                'store' => $this->storeName((int) $customer->getData('store_id')),
                'status' => '',
                'status_label' => '',
                'tone' => '',
                'total' => '',
            ];
        }

        return ['items' => $items, 'total' => max(count($items), (int) $collection->getSize())];
    }

    /** @return array<string, string> status code => admin label */
    private function statusLabels(): array
    {
        if ($this->statusLabels === null) {
            $this->statusLabels = [];
            foreach ($this->orderConfig->getStatuses() as $code => $label) {
                $this->statusLabels[(string) $code] = (string) $label;
            }
        }

        return $this->statusLabels;
    }

    private function storeName(int $storeId): string
    {
        if ($storeId <= 0) {
            return '';
        }
        if (!isset($this->storeNames[$storeId])) {
            try {
                $this->storeNames[$storeId] = (string) $this->storeManager->getStore($storeId)->getName();
            } catch (Throwable) {
                $this->storeNames[$storeId] = '';
            }
        }

        return $this->storeNames[$storeId];
    }

    private function date(mixed $value): string
    {
        if (!is_string($value) || $value === '') {
            return '';
        }

        try {
            return $this->timezone->formatDateTime($value, IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE);
        } catch (Throwable) {
            return $value;
        }
    }

    private function money(mixed $amount, mixed $currency): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }

        $code = is_string($currency) && $currency !== '' ? $currency : null;

        return (string) $this->priceCurrency->format((float) $amount, false, 2, null, $code);
    }
}
