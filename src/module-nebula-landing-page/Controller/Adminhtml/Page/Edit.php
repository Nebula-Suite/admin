<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Controller\Adminhtml\Page;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_LandingPage::manage';

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly LandingPageRepositoryInterface $repository
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $pageId = (int) $this->getRequest()->getParam('page_id');

        if ($pageId > 0) {
            try {
                $this->repository->getById($pageId);
            } catch (NoSuchEntityException) {
                $this->messageManager->addErrorMessage(__('That landing page no longer exists.'));

                return $this->resultRedirectFactory->create()->setPath('*/*/index');
            }
        }

        $page = $this->pageFactory->create();
        $page->setActiveMenu(self::ADMIN_RESOURCE);
        $page->getConfig()->getTitle()
            ->prepend((string) ($pageId > 0 ? __('Edit Landing Page') : __('New Landing Page')));

        return $page;
    }
}
