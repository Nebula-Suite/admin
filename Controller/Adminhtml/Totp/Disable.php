<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Totp;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;

/**
 * Turn it off, taking the recovery codes with it.
 *
 * No confirmation code is demanded to disable. That is deliberate and it is a trade: demanding one
 * would mean somebody whose authenticator is lost, and whose recovery codes are lost with it, could
 * not clear the factor even while holding a valid admin session. The gate that will enforce this
 * factor makes reaching this page at all proof enough, because a session that has not passed the
 * challenge cannot get here.
 */
class Disable extends AbstractTwoStepAction implements HttpPostActionInterface
{
    public function execute(): ResultInterface
    {
        $adminUserId = $this->currentAdminUserId();
        if ($adminUserId === null) {
            return $this->backToTwoStepPage();
        }

        $this->twoStep->disable($adminUserId);
        $this->messageManager->addSuccessMessage(__('Two-step verification is off.'));

        return $this->backToTwoStepPage();
    }
}
