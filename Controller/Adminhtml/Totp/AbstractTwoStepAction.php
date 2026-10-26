<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Totp;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\Controller\Result\Redirect;
use Magento\User\Model\User;
use Nebula\Passkey\Model\Totp\AdminTwoStep;

/**
 * What the four writing actions share: whose second factor this is, and where to go afterwards.
 *
 * WHY THE ID IS RESOLVED HERE AND NOT IN EACH ACTION
 *
 * Four copies of the same three lines is the shape this estate has learned to name once. It also
 * puts the null case in one place: `getUser()` is not declared on Magento's `Auth\Session` at all
 * and resolves through `SessionManager::__call`, so nothing about its signature stops it answering
 * null. Every action here is behind an ACL and therefore always has an administrator in practice,
 * which is exactly why an unguarded `->getId()` would survive review and fail on the one request
 * that does not.
 *
 * WHY EVERY WRITE IS A POST
 *
 * A GET that started an enrolment could be triggered by an image tag on any page an administrator
 * visits, and the effect would be to replace the authenticator they already rely on. The same
 * reasoning the storefront actions record, and it applies harder here: the CSRF surface of an admin
 * session is every page in the admin.
 */
abstract class AbstractTwoStepAction extends Action
{
    /**
     * Managing your OWN second factor, so it sits beside `passkey_manage` rather than under it.
     * Everyone who can reach the admin needs it, because without it they cannot turn the factor on
     * at all. Taking somebody ELSE'S away is `revoke_others`, which is a different act.
     */
    public const ADMIN_RESOURCE = 'Nebula_Passkey::two_step_manage';

    public function __construct(
        Context $context,
        protected readonly BackendAuthSession $authSession,
        protected readonly AdminTwoStep $twoStep
    ) {
        parent::__construct($context);
    }

    /**
     * The signed-in administrator's id, or null when there is not one.
     */
    protected function currentAdminUserId(): ?int
    {
        $user = $this->authSession->getUser();

        return $user instanceof User && $user->getId() !== null ? (int) $user->getId() : null;
    }

    protected function backToTwoStepPage(): Redirect
    {
        return $this->resultRedirectFactory->create()->setPath('nebulapasskey/totp/index');
    }
}
