<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Totp;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;
use Magento\User\Model\User;
use Nebula\Passkey\Model\Totp\TotpVerificationSessionInterface;
use Nebula\Passkey\Model\TwoFactor\AdminTwoStepEnforcement;

/**
 * "Enter the code from your authenticator app."
 *
 * ITS ACL RESOURCE IS `Magento_Backend::admin`, WHICH EVERY ADMINISTRATOR HAS, AND THAT IS LOAD
 * BEARING. The obvious choice is `two_step_manage`, the resource the enrolment page uses, and it
 * would be a lockout: an administrator enrols, a role change later removes that resource, and they
 * are then held by the gate at a challenge they no longer have permission to reach. The page that
 * lets somebody back IN cannot be behind a privilege that can be taken away.
 *
 * The guard below is the mirror of the gate's: it refuses anybody who is not mid-verification, so
 * the page cannot be used to mint a code prompt for a factor nobody is being asked for.
 */
class Challenge extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Backend::admin';

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly BackendAuthSession $authSession,
        private readonly AdminTwoStepEnforcement $enforcement,
        private readonly TotpVerificationSessionInterface $totpSession
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $adminUserId = $this->currentAdminUserId();

        // Nothing outstanding: either there is no second factor, or it has already been used in
        // this session. Rendering the form anyway would invite a code that is then spent for
        // nothing, and a spent code cannot answer the challenge it was meant for.
        if (
            $adminUserId === null
            || $this->totpSession->isVerified()
            || !$this->enforcement->isRequiredFor($adminUserId)
        ) {
            return $this->resultRedirectFactory->create()->setPath('adminhtml/dashboard');
        }

        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->prepend((string) __('Two-step verification'));

        return $page;
    }

    private function currentAdminUserId(): ?int
    {
        $user = $this->authSession->getUser();

        return $user instanceof User && $user->getId() !== null ? (int) $user->getId() : null;
    }
}
