<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Totp;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;

/**
 * Prove the enrolment by producing a code from it, and turn the factor on.
 *
 * The fresh recovery codes go on the session rather than into the redirect, because they are shown
 * once and a query string is written to history, proxy logs and the browser's address bar.
 */
class Confirm extends AbstractTwoStepAction implements HttpPostActionInterface
{
    public const FRESH_CODES_KEY = 'nebula_passkey_fresh_admin_recovery_codes';

    public function execute(): ResultInterface
    {
        $adminUserId = $this->currentAdminUserId();
        if ($adminUserId === null) {
            return $this->backToTwoStepPage();
        }

        $codes = $this->twoStep->confirmEnrolment(
            $adminUserId,
            (string) $this->getRequest()->getParam('code', '')
        );

        if ($codes === null) {
            $this->messageManager->addErrorMessage(
                __('That code was not correct. Check your authenticator app and try again.')
            );

            return $this->backToTwoStepPage();
        }

        $this->authSession->setData(self::FRESH_CODES_KEY, $codes);
        $this->messageManager->addSuccessMessage(__('Two-step verification is on.'));

        return $this->backToTwoStepPage();
    }
}
