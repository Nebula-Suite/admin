<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Controller\Adminhtml\Merchandiser;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;

/**
 * The merchandiser page. `nebula/merchandiser/index/id/<categoryId>`.
 *
 * A route of its own rather than a tab inside the category form, and that is
 * the point rather than a convenience: the page has no category form on it, so
 * it has no `category_products` field, so the failure documented in
 * `decisions/merchandiser-writes-a-diff.md` is not fixed here, it is impossible
 * here. The only writer is the diff endpoint.
 *
 * It also buys room. A tab shares its width with a form; a route does not, and
 * the toolbar this page grows (metrics, strategies, bulk actions, preview) does
 * not fit beside a form.
 */
class Index extends Action implements HttpGetActionInterface
{
    /**
     * The resource that already guards editing a category. Merchandising is
     * editing a category, so no role has to be re-granted anything.
     */
    public const ADMIN_RESOURCE = 'Magento_Catalog::categories';

    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Magento_Catalog::catalog_categories');
        $resultPage->getConfig()->getTitle()->prepend((string) __('Category Merchandiser'));

        return $resultPage;
    }
}
