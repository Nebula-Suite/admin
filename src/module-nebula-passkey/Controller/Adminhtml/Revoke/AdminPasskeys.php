<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Revoke;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Passkey\Model\Recovery\CredentialRevoker;

/**
 * Remove every passkey belonging to an administrator.
 *
 * Extends Magento's backend Action rather than implementing ActionInterface, unlike the JSON
 * endpoints in this module: this is a form post from a page, so it wants the ACL check, the form
 * key validation and the redirect handling that come with it for free.
 */
class AdminPasskeys extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_Passkey::revoke_others';

    public function __construct(
        Context $context,
        private readonly CredentialRevoker $revoker,
        private readonly UserContextInterface $userContext
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $userId = (int) $this->getRequest()->getParam('user_id');
        $redirect = $this->resultRedirectFactory->create();

        if ($userId === 0) {
            $this->messageManager->addErrorMessage(__('No admin user was named.'));

            return $redirect->setPath('adminhtml/user/index');
        }

        $removed = $this->revoker->revokeAdminPasskeys(
            $userId,
            (int) $this->userContext->getUserId()
        );

        $this->messageManager->addSuccessMessage(
            $removed === 0
                ? __('That user had no passkeys to remove.')
                : __('Removed %1 passkey(s). The user can register a new one after signing in.', $removed)
        );

        return $redirect->setPath('adminhtml/user/edit', ['user_id' => $userId]);
    }
}
