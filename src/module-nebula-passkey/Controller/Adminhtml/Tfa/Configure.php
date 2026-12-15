<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\TfaProviderSessionInterface;
use Nebula\Passkey\Model\TwoFactor\AdminPasskeyFactor;

/**
 * Enrolment. Reached from the selection screen, and only while Magento says a new provider may be
 * configured in this session.
 *
 * WHY THIS DOES NOT EXTEND `AbstractConfigureAction`
 *
 * That base additionally requires a configuration token, which arrives by email and exists to prove
 * control of the mailbox before an authenticator app is enrolled. A passkey enrolment is not the
 * same transaction: the ceremony is performed live by an authenticator the administrator is holding,
 * bound to this origin by the browser, and its result is verified against a challenge this server
 * issued seconds earlier. The mailbox round-trip proves possession of a mailbox; the ceremony
 * proves possession of the authenticator that will actually be the factor.
 *
 * What is kept is the flag Magento sets when it has decided this session may configure something:
 * without it this controller redirects, exactly as `AbstractConfigureAction` does.
 */
class Configure extends AbstractPasskeyTfaAction implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        TfaInterface $tfa,
        BackendAuthSession $authSession,
        private readonly TfaProviderSessionInterface $tfaProviderSession,
        private readonly AdminPasskeyFactor $passkeyFactor
    ) {
        parent::__construct($context, $tfa, $authSession);
    }

    public function execute()
    {
        if (!$this->tfaProviderSession->isNewProviderConfigurationAllowed()) {
            return $this->_redirect('tfa/tfa/requestconfig');
        }

        // Already enrolled means the question is "prove it", not "set it up".
        if ($this->isPasskeyActive()) {
            return $this->_redirect('nebulapasskey/tfa/auth');
        }

        $user = $this->currentUser();
        if ($user !== null && $this->passkeyFactor->adoptExisting((int) $user->getId())) {
            return $this->_redirect('nebulapasskey/tfa/auth');
        }

        return $this->resultFactory->create(ResultFactory::TYPE_PAGE);
    }
}
