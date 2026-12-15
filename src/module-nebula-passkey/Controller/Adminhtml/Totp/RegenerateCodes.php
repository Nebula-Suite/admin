<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Totp;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;

/**
 * Issue a fresh batch, making the previous one worthless.
 *
 * The point of the discard: somebody who thinks their printed codes were seen needs a way to be
 * sure the old ones stop working, and that is only true if regenerating deletes rather than adds.
 */
class RegenerateCodes extends AbstractTwoStepAction implements HttpPostActionInterface
{
    public function execute(): ResultInterface
    {
        $adminUserId = $this->currentAdminUserId();
        if ($adminUserId === null) {
            return $this->backToTwoStepPage();
        }

        if (!$this->twoStep->isOn($adminUserId)) {
            $this->messageManager->addErrorMessage(
                __('Turn two-step verification on before generating recovery codes.')
            );

            return $this->backToTwoStepPage();
        }

        $this->authSession->setData(
            Confirm::FRESH_CODES_KEY,
            $this->twoStep->regenerateRecoveryCodes($adminUserId)
        );
        $this->messageManager->addSuccessMessage(
            __('New recovery codes are ready. The previous ones no longer work.')
        );

        return $this->backToTwoStepPage();
    }
}
