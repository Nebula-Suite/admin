<?php

declare(strict_types=1);

namespace Nebula\Grid\Controller\Adminhtml\Grid;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Nebula\Grid\Model\Selection\ProductSource;

/**
 * Legacy product autocomplete endpoint (`nebula/grid/productSearch`), kept for
 * back-compat. Delegates to {@see ProductSource} so the product query has one
 * home. New callers use the generic `nebula/selection/search?source=catalog_product`.
 */
class ProductSearch extends Action implements HttpGetActionInterface
{
    private const MAX_LIMIT = 100;

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly ProductSource $productSource
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $result = $this->jsonFactory->create();
        $query = (string) $this->getRequest()->getParam('q', '');
        $rawLimit = (int) $this->getRequest()->getParam('limit', 20);
        $limit = max(1, min($rawLimit, self::MAX_LIMIT));
        $exclude = (string) $this->getRequest()->getParam('exclude', '');
        $excludeValues = $exclude !== '' ? array_map('trim', explode(',', $exclude)) : [];

        return $result->setData(['items' => $this->productSource->search($query, 1, $limit, $excludeValues)]);
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    protected function _isAllowed(): bool
    {
        return $this->_authorization->isAllowed($this->productSource->getAclResource());
    }
}
