<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use Nebula\Roles\Model\PostedStock;
use Nebula\Roles\Model\StockValues;

/**
 * Enforces the inventory permission when the product form is saved.
 *
 * Runs before the plugins that fill in sections the form did not render, so those find the stock present.
 */
class ProtectProductStock
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UserContextInterface $userContext,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly PostedStock $postedStock,
        private readonly ManagerInterface $messageManager,
        private readonly RedirectFactory $redirectFactory
    ) {
    }

    /**
     * @param Save $subject
     * @param callable $proceed
     * @return mixed
     */
    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $request = $subject->getRequest();
        if (
            !$request instanceof Http
            || !$this->userContext->getUserId()
            || $this->authorization->isAllowed(StockValues::RESOURCE)
        ) {
            return $proceed();
        }

        $id = (int) $request->getParam('id');
        $storeId = (int) $request->getParam('store', 0);
        try {
            $stored = $id === 0 ? null : $this->productRepository->getById($id, false, $storeId, true);
        } catch (NoSuchEntityException) {
            return $proceed();
        }

        if ($this->postedStock->changesStock($request, $stored)) {
            $this->messageManager->addErrorMessage(
                (string) __('Your role does not allow changing product inventory. The product was not saved.')
            );

            return $stored === null
                ? $this->redirectFactory->create()->setPath('catalog/*/new', ['_current' => true])
                : $this->redirectFactory->create()
                    ->setPath('catalog/*/edit', ['id' => $id, 'store' => $storeId, '_current' => true]);
        }

        $this->postedStock->keepStored($request, $stored);

        return $proceed();
    }
}
