<?php

declare(strict_types=1);

namespace Nebula\Media\Controller\Adminhtml\Browser;

use Magento\Framework\App\Action\HttpPostActionInterface;

class RenameDirectory extends AbstractJson implements HttpPostActionInterface
{
    protected function executeAction(): array
    {
        return $this->mediaPicker->renameDirectory(
            $this->getRequest()->getParam('path'),
            (string) $this->getRequest()->getParam('name'),
            $this->listingView()
        );
    }
}
