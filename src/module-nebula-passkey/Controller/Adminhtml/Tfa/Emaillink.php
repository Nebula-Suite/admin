<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\UserConfigRequestManagerInterface;
use Psr\Log\LoggerInterface;
use Nebula\Passkey\Model\TwoFactor\SetupMailNotice;

/**
 * "Email me a setup link", and its Resend, from the selection screen.
 *
 * The mail itself is Magento's: the same sender `Tfa\Requestconfig` calls, with its token and
 * template. What this adds is that the outcome is recorded and shown on the screen the
 * administrator is looking at, sent or failed, instead of a promise on a button.
 */
class Emaillink extends AbstractPasskeyTfaAction implements HttpGetActionInterface, HttpPostActionInterface
{
    /**
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Magento\TwoFactorAuth\Api\TfaInterface $tfa
     * @param \Magento\Backend\Model\Auth\Session $authSession
     * @param \Magento\TwoFactorAuth\Api\UserConfigRequestManagerInterface $configRequestManager
     * @param \Nebula\Passkey\Model\TwoFactor\SetupMailNotice $mailNotice
     * @param \Psr\Log\LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        TfaInterface $tfa,
        BackendAuthSession $authSession,
        private readonly UserConfigRequestManagerInterface $configRequestManager,
        private readonly SetupMailNotice $mailNotice,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context, $tfa, $authSession);
    }

    /**
     * Offered for every provider, so it must not depend on the passkey being one the shop allows.
     */
    protected function _isAllowed()
    {
        return $this->isSignedInWithAcl();
    }

    /**
     * @inheritDoc
     */
    public function execute()
    {
        $user = $this->currentUser();
        $now = time();

        if ($user === null) {
            return $this->_redirect('adminhtml/auth/login');
        }

        if (!$this->mailNotice->canSend($now)) {
            $this->messageManager->addNoticeMessage(
                __('A setup link was sent less than a minute ago. Check your inbox before sending another.')
            );

            return $this->_redirect('nebulapasskey/tfa/select');
        }

        try {
            $this->configRequestManager->sendConfigRequestTo($user);
            $status = SetupMailNotice::STATUS_SENT;
        } catch (AuthorizationException $e) {
            $status = SetupMailNotice::STATUS_NOT_PERMITTED;
        } catch (\Throwable $e) {
            $this->logger->error(
                'Nebula Passkey: the two-factor setup mail to admin user ' . $user->getId() . ' failed: '
                . $e->getMessage(),
                ['exception' => $e]
            );
            $status = SetupMailNotice::STATUS_FAILED;
        }

        $this->mailNotice->record($status, (string) $user->getEmail(), $now);

        return $this->_redirect('nebulapasskey/tfa/select');
    }
}
