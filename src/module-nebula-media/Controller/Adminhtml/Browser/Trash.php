<?php

declare(strict_types=1);

namespace Nebula\Media\Controller\Adminhtml\Browser;

use Magento\Framework\App\Action\HttpPostActionInterface;

class Trash extends AbstractJson implements HttpPostActionInterface
{
    protected function executeAction(): array
    {
        $files = $this->getRequest()->getParam('files');

        return $this->mediaPicker->trashFiles(
            array_map('strval', is_array($files) ? $files : array_filter([$files])),
            $this->getRequest()->getParam('path'),
            $this->listingView()
        );
    }
}
