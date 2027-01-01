<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Nebula\Passkey\Controller\Adminhtml\Passkey\Index as PasskeysPage;

/**
 * The offer to add a passkey on this device, after signing in with one from another device.
 *
 * Ships hidden. Only the browser knows which device held the passkey, so passkey-offer.js decides.
 */
class DeviceOffer extends Template
{
    /**
     * Sign-in and passkey pages, where the offer would interrupt a step or point at the page itself.
     */
    private const SILENT_MODULES = ['nebulapasskey', 'tfa'];

    /**
     * @var string
     */
    protected $_template = 'Nebula_Passkey::passkey/device-offer.phtml';

    /**
     * @param \Magento\Backend\Block\Template\Context $context
     * @param \Magento\Backend\Model\Auth\Session $authSession
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly BackendAuthSession $authSession,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return bool
     */
    public function shouldRender(): bool
    {
        return $this->authSession->isLoggedIn()
            && !in_array($this->getRequest()->getRouteName(), self::SILENT_MODULES, true)
            && $this->_authorization->isAllowed(PasskeysPage::ADMIN_RESOURCE);
    }

    /**
     * @return int
     */
    public function getAccountId(): int
    {
        return (int) $this->authSession->getUser()?->getId();
    }

    /**
     * @return string
     */
    public function getPasskeysUrl(): string
    {
        return $this->getUrl('nebulapasskey/passkey/index');
    }

    /**
     * @return string
     */
    protected function _toHtml()
    {
        return $this->shouldRender() ? parent::_toHtml() : '';
    }
}
