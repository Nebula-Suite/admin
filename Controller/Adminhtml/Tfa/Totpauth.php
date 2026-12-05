<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;

/**
 * The challenge for an administrator whose active second factor is the authenticator app.
 */
class Totpauth extends AbstractTotpTfaAction implements HttpGetActionInterface
{
    /**
     * @inheritDoc
     */
    public function execute()
    {
        if (!$this->isTotpActive()) {
            return $this->_redirect('tfa/tfa/index');
        }

        return $this->resultFactory->create(ResultFactory::TYPE_PAGE);
    }
}
