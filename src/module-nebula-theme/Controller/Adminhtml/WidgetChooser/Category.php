<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\WidgetChooser;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Nebula\Theme\ViewModel\WidgetChooser\CatalogCategory;

/**
 * One page of the category chooser, fetched when its modal opens rather than rendered into every page
 * that carries the chooser.
 *
 * GET `nebula/widgetchooser/category?q=gear&page=1`
 */
class Category extends Action implements HttpGetActionInterface
{
    /** Core's own category widget controllers asks for the same resource. */
    public const ADMIN_RESOURCE = 'Magento_Catalog::categories';

    public const PAGE_SIZE = 100;

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly CatalogCategory $chooser
    ) {
        parent::__construct($context);
    }

    /**
     * @return Json
     */
    public function execute(): Json
    {
        $request = $this->getRequest();

        return $this->jsonFactory->create()->setData($this->chooser->search(
            trim((string) $request->getParam('q', '')),
            max(1, (int) $request->getParam('page', 1)),
            self::PAGE_SIZE,
        ));
    }
}
