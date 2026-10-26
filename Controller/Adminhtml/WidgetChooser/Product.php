<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\WidgetChooser;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Nebula\Theme\ViewModel\WidgetChooser\CatalogProduct;

/**
 * One page of the product chooser, fetched when its modal opens rather than rendered into every page
 * that carries the chooser.
 *
 * GET `nebula/widgetchooser/product?q=yoga&page=1`
 */
class Product extends Action implements HttpGetActionInterface
{
    /** Core's own product widget chooser asks for the same resource. */
    public const ADMIN_RESOURCE = 'Magento_Widget::widget_instance';

    public const PAGE_SIZE = 100;

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly CatalogProduct $chooser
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
