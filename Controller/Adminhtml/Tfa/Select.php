<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\TwoFactorAuth\Api\TfaInterface;

/**
 * The one screen an administrator sees before they have any second factor: which one to set up.
 */
class Select extends AbstractPasskeyTfaAction implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        TfaInterface $tfa,
        BackendAuthSession $authSession
    ) {
        parent::__construct($context, $tfa, $authSession);
    }

    public function execute()
    {
        $user = $this->currentUser();

        // Nothing left to set up means this screen has no question to ask. Handing back to
        // Magento's entry point rather than rendering an empty list keeps one description of what
        // happens next, in the controller that already owns it.
        if ($user !== null && $this->tfa->getProvidersToActivate((int) $user->getId()) === []) {
            return $this->_redirect('tfa/tfa/index');
        }

        return $this->resultFactory->create(ResultFactory::TYPE_PAGE);
    }
}
