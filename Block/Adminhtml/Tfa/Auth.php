<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Adminhtml\Tfa;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\Data\Form\FormKey;
use Nebula\Passkey\Api\V1\AdminAuthenticationOptionsInterface;

/**
 * The challenge an administrator sees when a passkey is their active second factor.
 *
 * Scoped to the signed-in account rather than left discoverable: the session already names who is
 * signing in, so the request options carry only that account's credentials and a different
 * administrator's authenticator is never offered.
 */
class Auth extends Template
{
    protected $_template = 'Nebula_Passkey::tfa/auth.phtml';

    public function __construct(
        Context $context,
        private readonly AdminAuthenticationOptionsInterface $authenticationOptions,
        private readonly BackendAuthSession $authSession,
        private readonly FormKey $passkeyFormKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getAuthenticationOptionsJson(): string
    {
        return $this->authenticationOptions->generate((string) $this->authSession->getUser()->getUserName());
    }

    public function getPostUrl(): string
    {
        return $this->getUrl('nebulapasskey/tfa/authpost');
    }

    public function getLogoutUrl(): string
    {
        return $this->getUrl('adminhtml/auth/logout');
    }

    public function getFormKey(): string
    {
        return $this->passkeyFormKey->getFormKey();
    }

    public function getPasskeyCoreUrl(): string
    {
        return $this->getViewFileUrl('Nebula_Passkey::js/passkey-core.js');
    }
}
