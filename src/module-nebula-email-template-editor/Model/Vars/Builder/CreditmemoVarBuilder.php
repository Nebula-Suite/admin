<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Vars\Builder;

use Magento\Framework\App\Area;
use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Payment\Model\InfoInterface;
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\Data\OrderAddressInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order\StatusLabel;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Model\Record\IncrementIdResolver;
use Nebula\EmailTemplateEditor\Model\Vars\VarBuilderInterface;
use Throwable;

/**
 * Mirrors the transport array built by
 * {@see \Magento\Sales\Model\Order\Email\Sender\CreditmemoSender::send()} so
 * a credit memo preview matches the real notification email.
 */
class CreditmemoVarBuilder implements VarBuilderInterface
{
    public function __construct(
        private readonly CreditmemoRepositoryInterface $creditmemoRepository,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly PaymentHelper $paymentHelper,
        private readonly StatusLabel $statusLabel,
        private readonly IncrementIdResolver $incrementIdResolver,
        private readonly LoggerInterface $logger
    ) {
    }

    public function build(string $recordId, int $storeId): array
    {
        try {
            // Resolve the visible credit-memo increment_id → entity_id (see IncrementIdResolver).
            $entityId = $this->incrementIdResolver->resolve('creditmemo', $recordId, $storeId);
            if ($entityId <= 0) {
                throw new \Magento\Framework\Exception\NoSuchEntityException(
                    __('Credit memo "%1" was not found.', $recordId)
                );
            }
            $creditmemo = $this->creditmemoRepository->get($entityId);
            $order = $this->orderRepository->get((int) $creditmemo->getOrderId());
        } catch (Throwable $e) {
            $this->logger->notice('Nebula email editor: credit memo not found for preview.', [
                'recordId' => $recordId,
                'exception' => $e->getMessage(),
            ]);

            return [];
        }

        /** @var \Magento\Sales\Model\Order $order */
        $billing = $order->getBillingAddress();
        $shipping = $order->getShippingAddress();

        return [
            'order' => $order,
            'order_id' => $order->getEntityId(),
            'creditmemo' => $creditmemo,
            'creditmemo_id' => $creditmemo->getEntityId(),
            'comment' => $creditmemo->getData('customer_note_notify')
                ? (string) $creditmemo->getData('customer_note')
                : '',
            'billing' => $billing,
            'payment_html' => $this->getPaymentHtml($order, $storeId),
            'store' => $this->resolveStore($storeId),
            'formattedShippingAddress' => $this->formatAddress($shipping),
            'formattedBillingAddress' => $this->formatAddress($billing),
            'order_data' => [
                'customer_name' => $this->customerName($order),
                'is_not_virtual' => !$order->getIsVirtual(),
                'email_customer_note' => $order->getData('customer_note_notify')
                    ? (string) $order->getData('customer_note')
                    : '',
                'frontend_status_label' => (string) $this->statusLabel->getStatusFrontendLabel(
                    $order->getStatus(),
                    Area::AREA_FRONTEND,
                    $storeId
                ),
            ],
        ];
    }

    private function getPaymentHtml(OrderInterface $order, int $storeId): string
    {
        $payment = $order->getPayment();
        if (!$payment instanceof InfoInterface) {
            // Sales' OrderPaymentInterface does not extend InfoInterface, but every
            // concrete implementation (Magento\Sales\Model\Order\Payment) does; this
            // narrows for PaymentHelper::getInfoBlockHtml() without weakening the
            // null-safety already covered by the instanceof check.
            return '';
        }

        try {
            return (string) $this->paymentHelper->getInfoBlockHtml($payment, $storeId);
        } catch (Throwable $e) {
            return '';
        }
    }

    private function resolveStore(int $storeId): ?StoreInterface
    {
        try {
            return $this->storeManager->getStore($storeId);
        } catch (Throwable $e) {
            return null;
        }
    }

    private function formatAddress(?OrderAddressInterface $address): string
    {
        if ($address === null) {
            return '';
        }

        $parts = array_filter([
            trim($address->getFirstname() . ' ' . $address->getLastname()),
            $address->getCompany(),
            implode(', ', $address->getStreet() ?? []),
            trim($address->getCity() . ', ' . $address->getRegion() . ' ' . $address->getPostcode()),
            $address->getCountryId(),
        ]);

        return implode("\n", $parts);
    }

    private function customerName(OrderInterface $order): string
    {
        $firstname = $order->getCustomerFirstname();
        if ($firstname === null) {
            return (string) __('Guest');
        }

        return trim($firstname . ' ' . $order->getCustomerLastname());
    }
}
