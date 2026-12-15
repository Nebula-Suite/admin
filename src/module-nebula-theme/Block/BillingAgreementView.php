<?php

declare(strict_types=1);

namespace Nebula\Theme\Block;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Paypal\Model\Billing\Agreement;
use Magento\Paypal\Model\Billing\AgreementFactory;
use Magento\Paypal\Model\ResourceModel\Billing\Agreement as AgreementResource;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;

/**
 * The PayPal billing agreement detail page, built the way the sales detail
 * views are: a block plus a template plus a layout override.
 *
 * Nothing here is editable — core's own container removes Save and Reset and
 * leaves only Back, Cancel and Delete — so there is no form to convert, only a
 * page to render.
 */
class BillingAgreementView extends Template
{
    /** @var string ACL that governs cancelling and deleting an agreement. */
    private const MANAGE_ACL = 'Magento_Paypal::actions_manage';

    private ?Agreement $agreement = null;

    public function __construct(
        Context $context,
        private readonly AgreementFactory $agreementFactory,
        private readonly AgreementResource $agreementResource,
        private readonly OrderCollectionFactory $orderCollectionFactory,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AuthorizationInterface $authorization,
        private readonly PriceCurrencyInterface $priceCurrency,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->setTemplate('Nebula_Theme::billing-agreement/view.phtml');
    }

    public function getAgreement(): ?Agreement
    {
        if ($this->agreement === null) {
            $id = (int) $this->getRequest()->getParam('agreement');

            if ($id) {
                $agreement = $this->agreementFactory->create()->load($id);
                $this->agreement = $agreement->getId() ? $agreement : null;
            }
        }

        return $this->agreement;
    }

    public function getCustomerEmail(): string
    {
        $customerId = $this->getAgreement()?->getCustomerId();

        if (!$customerId) {
            return '';
        }

        try {
            return (string) $this->customerRepository->getById((int) $customerId)->getEmail();
        } catch (\Exception) {
            return '';
        }
    }

    public function getCustomerUrl(): string
    {
        return $this->getUrl('customer/index/edit', ['id' => $this->getAgreement()?->getCustomerId()]);
    }

    public function getBackUrl(): string
    {
        return $this->getUrl('paypal/billing_agreement/');
    }

    /**
     * Orders placed against this agreement.
     *
     * Filtered through the resource model core uses for the same tab, so the
     * join stays in one place: the link table is `paypal_billing_agreement_order`
     * and nothing else knows its shape.
     *
     * @return \Magento\Sales\Model\Order[]
     */
    public function getRelatedOrders(): array
    {
        $agreement = $this->getAgreement();

        if (!$agreement || !$agreement->getId()) {
            return [];
        }

        $orders = $this->orderCollectionFactory->create();
        $this->agreementResource->addOrdersFilter($orders, (int) $agreement->getId());
        $orders->setOrder('created_at', 'desc');

        return array_values($orders->getItems());
    }

    public function getOrderUrl(int|string|null $orderId): string
    {
        return $this->getUrl('sales/order/view', ['order_id' => $orderId]);
    }

    public function canManage(): bool
    {
        return $this->authorization->isAllowed(self::MANAGE_ACL);
    }

    public function canCancel(): bool
    {
        return $this->canManage() && (bool) $this->getAgreement()?->canCancel();
    }

    public function getCancelUrl(): string
    {
        return $this->getUrl('paypal/billing_agreement/cancel', [
            'agreement' => $this->getAgreement()?->getAgreementId(),
        ]);
    }

    public function getDeleteUrl(): string
    {
        return $this->getUrl('paypal/billing_agreement/delete', [
            'agreement' => $this->getAgreement()?->getAgreementId(),
        ]);
    }

    public function formatPrice(float|string|null $price, ?int $storeId = null): string
    {
        return $this->priceCurrency->format((float) $price, false, 2, $storeId);
    }
}
