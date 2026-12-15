<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;

/**
 * The challenge, for an administrator whose active second factor is a passkey.
 */
class Auth extends AbstractPasskeyTfaAction implements HttpGetActionInterface
{
    public function execute()
    {
        if (!$this->isPasskeyActive()) {
            return $this->_redirect('tfa/tfa/index');
        }

        return $this->resultFactory->create(ResultFactory::TYPE_PAGE);
    }
}
