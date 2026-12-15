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
 * Clear a customer's two-step verification.
 *
 * The reason this endpoint exists at all: a customer who has lost both their phone and their
 * recovery codes cannot get back into their account by any other route, and a storefront has no
 * help desk that can verify identity out of band. Without this, turning on a second factor is a
 * one-way door.
 */
class CustomerTwoStep extends Action implements HttpPostActionInterface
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

        $this->revoker->resetCustomerTwoStep($customerId, (int) $this->userContext->getUserId());

        $this->messageManager->addSuccessMessage(
            __('Two-step verification has been turned off for this customer, and their recovery '
                . 'codes no longer work. They can set it up again from their account.')
        );

        return $redirect->setPath('customer/index/edit', ['id' => $customerId]);
    }
}
