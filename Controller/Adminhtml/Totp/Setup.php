<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Totp;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;

/**
 * Begin an enrolment: mint a secret and return to the page that shows its QR code.
 *
 * Refusing when a second factor is already in force is the facade's rule rather than this
 * controller's, because it is a fact about the factor and not about the request.
 */
class Setup extends AbstractTwoStepAction implements HttpPostActionInterface
{
    public function execute(): ResultInterface
    {
        $adminUserId = $this->currentAdminUserId();
        if ($adminUserId === null) {
            return $this->backToTwoStepPage();
        }

        if (!$this->twoStep->beginEnrolment($adminUserId)) {
            $this->messageManager->addErrorMessage(
                __('Two-step verification is already on. Turn it off first if you want to set it up again.')
            );
        }

        return $this->backToTwoStepPage();
    }
}
