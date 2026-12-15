<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\AccountManagement;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Area;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Tells a customer that a member of staff set a new password on their account.
 *
 * WHY NOT `EmailNotificationInterface::credentialsChanged()`
 *
 * That is the obvious seam and it is the wrong one. It resolves to core's
 * `customer_password_reset_password_template`, whose text reads "We have
 * received a request to change ... password. If you have not authorized this
 * action, please contact us immediately." Both halves are false here: the
 * customer requested nothing and authorised nothing, so core's copy instructs
 * every single recipient to raise the alarm about something the store did on
 * purpose. The one mail whose job is to end the interaction would end it by
 * asking for another one.
 *
 * So the template is ours, and having one is then an opportunity rather than a
 * cost: the copy can say what actually happened.
 *
 * WHY THERE IS NO SECURITY ADVICE IN IT
 *
 * There was, briefly: a heading, a paragraph and two links to the passkey and
 * two-step pages. Removed on purpose. A customer reading this has not signed in
 * yet and still holds a password somebody else chose, so the first thing to do
 * is replace it, and a second call to action competes with that. The advice now
 * waits inside the account, where they arrive already signed in and one click
 * from acting on it.
 */
class PasswordChangedNotifier
{
    public const XML_PATH_TEMPLATE = 'nebula/customer_password/set_by_admin_template';

    /**
     * @param \Magento\Framework\Mail\Template\TransportBuilder $transportBuilder
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager
     * @param \Magento\Store\Model\App\Emulation $emulation
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly TransportBuilder $transportBuilder,
        private readonly StoreManagerInterface $storeManager,
        private readonly Emulation $emulation,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @param \Magento\Customer\Api\Data\CustomerInterface $customer
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     * @throws \Magento\Framework\Exception\MailException
     */
    public function notify(CustomerInterface $customer): void
    {
        $storeId = (int) ($customer->getStoreId() ?? $this->storeManager->getStore()->getId());
        $store = $this->storeManager->getStore($storeId);

        $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);

        try {
            $this->transportBuilder
                ->setTemplateIdentifier($this->getTemplateId($storeId))
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
                ->setTemplateVars([
                    'customer' => $customer,
                    'customer_name' => trim($customer->getFirstname() . ' ' . $customer->getLastname()),
                    'store' => $store,
                    'store_email' => (string) $this->scopeConfig->getValue(
                        'trans_email/ident_support/email',
                        ScopeInterface::SCOPE_STORE,
                        $storeId
                    ),
                ])
                ->setFromByScope(
                    $this->scopeConfig->getValue(
                        AccountManagement::XML_PATH_FORGOT_EMAIL_IDENTITY,
                        ScopeInterface::SCOPE_STORE,
                        $storeId
                    ),
                    $storeId
                )
                ->addTo((string) $customer->getEmail(), trim($customer->getFirstname() . ' ' . $customer->getLastname()))
                ->getTransport()
                ->sendMessage();
        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }
    }


    /**
     * @param int $storeId
     * @return string
     */
    private function getTemplateId(int $storeId): string
    {
        return (string) $this->scopeConfig->getValue(
            self::XML_PATH_TEMPLATE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }
}
