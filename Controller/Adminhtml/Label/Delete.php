<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Controller\Adminhtml\Label;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\ProductLabel\Api\V1\LabelRepositoryInterface;

class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_ProductLabel::manage';

    public function __construct(
        Context $context,
        private readonly LabelRepositoryInterface $repository
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $labelId = (int) $this->getRequest()->getParam('label_id');

        if ($labelId <= 0) {
            $this->messageManager->addErrorMessage(__('No product label was selected.'));

            return $redirect->setPath('*/*/index');
        }

        try {
            $this->repository->deleteById($labelId);
            $this->messageManager->addSuccessMessage(__('The product label was deleted.'));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $redirect->setPath('*/*/index');
    }
}
