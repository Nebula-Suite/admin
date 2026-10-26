<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Totp;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\User\Model\User;
use Nebula\Passkey\Model\Totp\TotpVerificationService;

/**
 * The submitted code, or a recovery code.
 *
 * One endpoint for both, because the administrator is answering one question ("prove it is you"),
 * and splitting it would mean two forms and a choice nobody wants to make while locked out.
 *
 * On `Magento_Backend::admin` for the reason the challenge is: the way back in must not sit behind
 * a privilege a role change can remove.
 */
class Verify extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Backend::admin';

    public function __construct(
        Context $context,
        private readonly BackendAuthSession $authSession,
        private readonly TotpVerificationService $verificationService
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $adminUserId = $this->currentAdminUserId();

        if ($adminUserId === null) {
            return $redirect->setPath('adminhtml/auth/login');
        }

        $outcome = $this->verificationService->verify(
            $adminUserId,
            (string) $this->getRequest()->getParam('code', '')
        );

        if ($outcome->accepted) {
            if ($outcome->recoveryCodeUsed) {
                $this->messageManager->addWarningMessage(
                    __(
                        'You signed in with a recovery code. %1 remain. Generate a new set from '
                        . 'System > Two-step Verification if you are running low.',
                        $outcome->recoveryCodesRemaining
                    )
                );
            }

            return $redirect->setPath('adminhtml/dashboard');
        }

        // One message for a wrong code, a spent code and a rate-limited attempt alike. Saying the
        // code was RIGHT but already used tells somebody holding a stolen phone that they have the
        // right secret, which is exactly the fact worth withholding.
        $this->messageManager->addErrorMessage($outcome->message);

        return $redirect->setPath('nebulapasskey/totp/challenge');
    }

    private function currentAdminUserId(): ?int
    {
        $user = $this->authSession->getUser();

        return $user instanceof User && $user->getId() !== null ? (int) $user->getId() : null;
    }
}
