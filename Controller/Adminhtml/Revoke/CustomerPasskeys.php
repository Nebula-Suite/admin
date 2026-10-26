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
 * Remove every passkey belonging to a customer.
 */
class CustomerPasskeys extends Action implements HttpPostActionInterface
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
        $customerId = (int) $this->getRequest()->getParam('customer_id');
        $redirect = $this->resultRedirectFactory->create();

        if ($customerId === 0) {
            $this->messageManager->addErrorMessage(__('No customer was named.'));

            return $redirect->setPath('customer/index/index');
        }

        $removed = $this->revoker->revokeCustomerPasskeys(
            $customerId,
            (int) $this->userContext->getUserId()
        );

        $this->messageManager->addSuccessMessage(
            $removed === 0
                ? __('That customer had no passkeys to remove.')
                : __('Removed %1 passkey(s). The customer can register a new one after signing in.', $removed)
        );

        return $redirect->setPath('customer/index/edit', ['id' => $customerId]);
    }
}
