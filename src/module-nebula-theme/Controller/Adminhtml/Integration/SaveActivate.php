<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\Integration;

use Magento\Integration\Controller\Adminhtml\Integration\Save;
use Magento\Integration\Model\Integration as IntegrationModel;

/**
 * Save & Activate on the integration form: core's save, then the access token an integration
 * never gets without activation.
 *
 * Core runs activation as a popup chain (permissions dialog, tokens dialog). The form already
 * carries the permissions, so the chain collapses to creating the token directly. An integration
 * with a callback and an identity link URL needs the third party to complete an OAuth exchange,
 * which cannot happen on a form post, so it is saved and left inactive.
 *
 * Core redirects relative to the current route, which here is this controller's and not the
 * integration screens'; the redirects are pinned to those screens instead.
 */
class SaveActivate extends Save
{
    private bool $saveFailed = false;

    public function execute(): void
    {
        parent::execute();
        if ($this->saveFailed) {
            return;
        }

        $request = $this->getRequest();
        $integrationId = (int) $request->getParam(self::PARAM_INTEGRATION_ID);
        $integration = $integrationId
            ? $this->_integrationService->get($integrationId)
            : $this->_integrationService->findByName((string) $request->getParam('name'));
        if (!$integration->getId()) {
            return;
        }

        if ($integration->getEndpoint() && $integration->getIdentityLinkUrl()) {
            $this->messageManager->addNoticeMessage(
                __(
                    "The integration '%1' uses OAuth token exchange and was saved but not activated.",
                    $this->escaper->escapeHtml($integration->getName())
                )
            );
            return;
        }

        $this->_oauthService->createAccessToken($integration->getConsumerId(), false);
        $integration->setStatus(IntegrationModel::STATUS_ACTIVE)->save();
        $this->messageManager->addSuccessMessage(
            __("The integration '%1' has been activated.", $this->escaper->escapeHtml($integration->getName()))
        );
    }

    protected function _redirect($path, $arguments = [])
    {
        $path = str_replace('*/*/', 'adminhtml/integration/', (string) $path);
        $this->saveFailed = $this->saveFailed || $path !== 'adminhtml/integration/';

        return parent::_redirect($path, $arguments);
    }
}
