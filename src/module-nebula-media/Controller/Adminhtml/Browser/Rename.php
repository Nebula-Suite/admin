<?php

declare(strict_types=1);

namespace Nebula\Media\Controller\Adminhtml\Browser;

use Magento\Framework\App\Action\HttpPostActionInterface;

class Rename extends AbstractJson implements HttpPostActionInterface
{
    protected function executeAction(): array
    {
        return $this->mediaPicker->renameFile(
            (string) $this->getRequest()->getParam('file'),
            (string) $this->getRequest()->getParam('name'),
            $this->getRequest()->getParam('path'),
            $this->listingView()
        );
    }
}
