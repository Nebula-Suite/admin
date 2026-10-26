<?php

declare(strict_types=1);

namespace Nebula\Media\Controller\Adminhtml\Browser;

use Magento\Framework\App\Action\HttpPostActionInterface;

class Move extends AbstractJson implements HttpPostActionInterface
{
    protected function executeAction(): array
    {
        // `files` arrives as a list because the grid has multi-select, and the model treats the
        // selection as one unit: the usage guard runs over all of it before a single file moves.
        $files = $this->getRequest()->getParam('files');

        return $this->mediaPicker->moveFiles(
            array_map('strval', is_array($files) ? $files : array_filter([$files])),
            $this->getRequest()->getParam('target'),
            $this->getRequest()->getParam('path'),
            $this->listingView()
        );
    }
}
