<?php

declare(strict_types=1);

namespace Nebula\Theme\Block;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Api\OrderPaymentRepositoryInterface;
use Magento\Sales\Api\TransactionRepositoryInterface;
use Magento\Sales\Model\Order\Payment\Transaction;
use Magento\Sales\Model\ResourceModel\Order\Payment\Transaction\CollectionFactory as TransactionCollectionFactory;

/**
 * The payment transaction detail page, as its sibling sales detail views
 * (order, invoice, shipment, credit memo) are built: a block plus a template
 * plus a layout override, rather than a NebulaForm. Nothing on the page is
 * editable — a transaction is a record of something a gateway already did.
 */
class TransactionView extends Template
{
    private ?Transaction $transaction = null;

    public function __construct(
        Context $context,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly TransactionCollectionFactory $transactionCollectionFactory,
        private readonly OrderPaymentRepositoryInterface $paymentRepository,
        private readonly AuthorizationInterface $authorization,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->setTemplate('Nebula_Theme::transactions/view.phtml');
    }

    public function getTransaction(): ?Transaction
    {
        if ($this->transaction === null) {
            $id = (int) $this->getRequest()->getParam('txn_id');

            if ($id) {
                try {
                    $loaded = $this->transactionRepository->get($id);
                    $this->transaction = $loaded instanceof Transaction ? $loaded : null;
                } catch (\Exception) {
                    $this->transaction = null;
                }
            }
        }

        return $this->transaction;
    }

    /**
     * Back goes to the order this transaction belongs to when there is one, and
     * to the transactions grid otherwise. Same rule as core's container.
     */
    public function getBackUrl(): string
    {
        $orderId = $this->getTransaction()?->getOrderId();

        return $orderId
            ? $this->getUrl('sales/order/view', ['order_id' => $orderId])
            : $this->getUrl('sales/transactions/');
    }

    public function getOrderUrl(): string
    {
        return $this->getUrl('sales/order/view', ['order_id' => $this->getTransaction()?->getOrderId()]);
    }

    public function getOrderIncrementId(): string
    {
        try {
            return (string) $this->getTransaction()?->getOrder()?->getIncrementId();
        } catch (\Exception) {
            return '';
        }
    }

    /**
     * The parent transaction's own view URL, or empty when this is a root
     * transaction. `parent_id` is the row id; `parent_txn_id` is the gateway's
     * string, and only the first is routable.
     */
    public function getParentUrl(): string
    {
        $parentId = $this->getTransaction()?->getParentId();

        return $parentId
            ? $this->getUrl('sales/transactions/view', ['txn_id' => $parentId])
            : '';
    }

    public function viewUrl(int|string|null $txnId): string
    {
        return $this->getUrl('sales/transactions/view', ['txn_id' => $txnId]);
    }

    /**
     * The gateway payload, flattened one level so a nested array reads as
     * `key/subkey`. Core's grid prints nested values with print_r; this at least
     * gives one row per leaf.
     *
     * @return array<string, string>
     */
    public function getRawDetails(): array
    {
        $raw = $this->getTransaction()?->getAdditionalInformation(Transaction::RAW_DETAILS);

        return is_array($raw) ? $this->flatten($raw) : [];
    }

    /**
     * @return \Magento\Sales\Model\Order\Payment\Transaction[]
     */
    public function getChildTransactions(): array
    {
        $transaction = $this->getTransaction();

        if (!$transaction || !$transaction->getId()) {
            return [];
        }

        $collection = $this->transactionCollectionFactory->create()
            ->addFieldToFilter('parent_id', $transaction->getId())
            ->setOrder('created_at', 'desc');

        return array_values($collection->getItems());
    }

    /**
     * Core offers Fetch only when the ACL allows it *and* the payment method can
     * actually ask the gateway. Most offline methods cannot, so on a stock
     * install the button is simply absent — which is correct, not missing.
     */
    public function canFetch(): bool
    {
        $transaction = $this->getTransaction();

        if (!$transaction || !$this->authorization->isAllowed('Magento_Sales::transactions_fetch')) {
            return false;
        }

        try {
            return (bool) $this->paymentRepository->get((int) $transaction->getPaymentId())
                ->getMethodInstance()
                ->canFetchTransactionInfo();
        } catch (\Exception) {
            return false;
        }
    }

    public function getFetchUrl(): string
    {
        return $this->getUrl('sales/transactions/fetch', ['txn_id' => $this->getTransaction()?->getId()]);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    private function flatten(array $values, string $prefix = ''): array
    {
        $flat = [];

        foreach ($values as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '/' . $key;

            if (is_array($value)) {
                $flat += $this->flatten($value, $path);
                continue;
            }

            $flat[$path] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        }

        return $flat;
    }
}
