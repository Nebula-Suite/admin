<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Customer;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/**
 * The offer to add a passkey on this device, after signing in with one from another device.
 *
 * Ships hidden. Only the browser knows which device held the passkey, so passkey-offer.js decides.
 */
class DeviceOffer extends Template
{
    private const SILENT_ROUTE = 'nebulapasskey';

    /**
     * @param \Magento\Framework\View\Element\Template\Context $context
     * @param \Magento\Customer\Model\Session $customerSession
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly CustomerSession $customerSession,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return bool
     */
    public function shouldRender(): bool
    {
        return $this->getAccountId() > 0
            && $this->getRequest()->getRouteName() !== self::SILENT_ROUTE;
    }

    /**
     * @return int
     */
    public function getAccountId(): int
    {
        return (int) $this->customerSession->getCustomerId();
    }

    /**
     * @return string
     */
    public function getPasskeysUrl(): string
    {
        return $this->getUrl('passkey/account_passkey');
    }

    /**
     * @return string
     */
    protected function _toHtml()
    {
        return $this->shouldRender() ? parent::_toHtml() : '';
    }
}
