<?php

declare(strict_types=1);

namespace Nebula\Media\Controller\Adminhtml\Browser;

use Magento\Framework\App\Action\HttpPostActionInterface;

class DeleteDirectory extends AbstractJson implements HttpPostActionInterface
{
    protected function executeAction(): array
    {
        return $this->mediaPicker->deleteDirectory(
            $this->getRequest()->getParam('path'),
            $this->listingView()
        );
    }
}
