<?php

declare(strict_types=1);

namespace Nebula\Media\Controller\Adminhtml\Browser;

use Magento\Framework\App\Action\HttpPostActionInterface;

class SaveAltText extends AbstractJson implements HttpPostActionInterface
{
    protected function executeAction(): array
    {
        return $this->mediaPicker->saveAltText(
            (string) $this->getRequest()->getParam('file'),
            (string) $this->getRequest()->getParam('alt')
        );
    }
}
