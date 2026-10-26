<?php

declare(strict_types=1);

namespace Nebula\Grid\Controller\Adminhtml\Selection;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Nebula\Component\Model\Selection\SelectionSourceRegistry;

/**
 * Hydrate stored selection values to labelled rows.
 * `nebula/selection/resolve?source=<alias>&values=a,b,c` -> { items: [...] }.
 * Used to show a saved SKU list as named product chips.
 */
class Resolve extends Action implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly SelectionSourceRegistry $registry
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $result = $this->jsonFactory->create();
        $sourceAlias = (string) $this->getRequest()->getParam('source', '');

        if (!$this->registry->has($sourceAlias)) {
            return $result->setData(['items' => []]);
        }

        $values = (string) $this->getRequest()->getParam('values', '');
        $list = $values !== '' ? array_map('trim', explode(',', $values)) : [];

        return $result->setData(['items' => $this->registry->get($sourceAlias)->resolve($list)]);
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    protected function _isAllowed(): bool
    {
        $sourceAlias = (string) $this->getRequest()->getParam('source', '');
        if (!$this->registry->has($sourceAlias)) {
            return false;
        }

        return $this->_authorization->isAllowed($this->registry->get($sourceAlias)->getAclResource());
    }
}
