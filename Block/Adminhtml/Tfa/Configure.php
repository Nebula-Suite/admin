<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Adminhtml\Tfa;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\Data\Form\FormKey;
use Nebula\Passkey\Api\V1\AdminRegistrationOptionsInterface;

/**
 * Enrolment screen for the passkey two-factor provider.
 *
 * The creation options are generated here rather than fetched over XHR, which is what the passkey
 * management page next door does. That page is reached by an administrator who has already passed
 * every gate; this one is reached by a session that has not, so an endpoint serving options to it
 * would have to be allowlisted past the two-factor observer and then guard itself all over again.
 * Rendering them into the page it belongs to removes the endpoint and the second guard with it.
 */
class Configure extends Template
{
    protected $_template = 'Nebula_Passkey::tfa/configure.phtml';

    public function __construct(
        Context $context,
        private readonly AdminRegistrationOptionsInterface $registrationOptions,
        private readonly BackendAuthSession $authSession,
        private readonly FormKey $passkeyFormKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * `{challengeToken, options}`, single use, spent by the post below.
     */
    public function getRegistrationOptionsJson(): string
    {
        return $this->registrationOptions->generate((int) $this->authSession->getUser()->getId());
    }

    public function getPostUrl(): string
    {
        return $this->getUrl('nebulapasskey/tfa/configurepost');
    }

    public function getSelectUrl(): string
    {
        return $this->getUrl('nebulapasskey/tfa/select');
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

    /**
     * Suggested label for the credential, so a list of authenticators is readable later.
     */
    public function getSuggestedName(): string
    {
        return (string) $this->authSession->getUser()->getUserName();
    }
}
