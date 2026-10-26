<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Controller\Adminhtml\Page;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;

class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_LandingPage::manage';

    public function __construct(
        Context $context,
        private readonly LandingPageRepositoryInterface $repository
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $pageId = (int) $this->getRequest()->getParam('page_id');

        if ($pageId <= 0) {
            $this->messageManager->addErrorMessage(__('No landing page was selected.'));

            return $redirect->setPath('*/*/index');
        }

        try {
            $this->repository->deleteById($pageId);
            $this->messageManager->addSuccessMessage(__('The landing page was deleted.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $redirect->setPath('*/*/index');
    }
}
