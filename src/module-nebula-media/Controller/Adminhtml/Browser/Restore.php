<?php

declare(strict_types=1);

namespace Nebula\Media\Controller\Adminhtml\Browser;

use Magento\Framework\App\Action\HttpPostActionInterface;

class Restore extends AbstractJson implements HttpPostActionInterface
{
    protected function executeAction(): array
    {
        return $this->mediaPicker->restoreTrash(
            (string) $this->getRequest()->getParam('batch'),
            $this->getRequest()->getParam('path'),
            $this->listingView()
        );
    }
}
