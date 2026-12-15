<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Controller\Adminhtml\Page;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;

/**
 * The grid's View link: sends the admin to the page on the storefront.
 *
 * A route rather than a URL column, because grid action URLs are built as admin routes and the
 * storefront URL depends on which store view the page is in. A page in several opens in the first;
 * one in all store views opens in the default store view.
 */
class View extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_LandingPage::manage';

    public function __construct(
        Context $context,
        private readonly LandingPageRepositoryInterface $repository,
        private readonly StoreManagerInterface $storeManager
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();

        try {
            $page = $this->repository->getById((int) $this->getRequest()->getParam('page_id'));
        } catch (NoSuchEntityException) {
            $this->messageManager->addErrorMessage(__('That landing page no longer exists.'));

            return $redirect->setPath('*/*/index');
        }

        $storeIds = array_values(array_filter($page->getStoreIds(), static fn (int $id): bool => $id > 0));
        $store = $storeIds === [] || in_array(0, $page->getStoreIds(), true)
            ? $this->storeManager->getDefaultStoreView()
            : $this->storeManager->getStore($storeIds[0]);

        if (!$store instanceof Store) {
            return $redirect->setPath('*/*/index');
        }

        return $redirect->setUrl($store->getBaseUrl(UrlInterface::URL_TYPE_LINK) . $page->getUrlKey());
    }
}
