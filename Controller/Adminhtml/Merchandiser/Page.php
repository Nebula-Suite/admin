<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Controller\Adminhtml\Merchandiser;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Nebula\Merchandiser\Controller\Adminhtml\AbstractJsonAction;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Config;
use Nebula\Merchandiser\Model\Preference\UserPreferences;

/**
 * One page of a category's assignments. `nebula/merchandiser/page`.
 *
 * The response always carries `total` alongside `items`, so the client cannot
 * mistake a page for the whole category. That is the same rule the reader
 * enforces, restated at the boundary where it would actually be broken.
 */
class Page extends AbstractJsonAction implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        LoggerInterface $logger,
        private readonly Reader $reader,
        private readonly UserPreferences $preferences,
        private readonly Config $config
    ) {
        parent::__construct($context, $jsonFactory, $logger);
    }

    protected function handle(): array
    {
        $effective = $this->preferences->effective();
        $requested = (int) $this->getRequest()->getParam('page_size', 0);
        $pageSize = $requested > 0 ? $this->config->clampPageSize($requested) : $effective['page_size'];

        return $this->reader->page(
            $this->categoryId(),
            (int) $this->getRequest()->getParam('page', 1),
            $pageSize,
            $this->storeId(),
            (string) $this->getRequest()->getParam('q', '')
        );
    }
}
