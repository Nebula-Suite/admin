<?php

declare(strict_types=1);

namespace {{namespace}}\Controller\Adminhtml\{{entity}};

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use {{namespace}}\Api\{{entity}}RepositoryInterface;

class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = '{{aclResource}}';

    public function __construct(
        Context $context,
        private readonly {{entity}}RepositoryInterface $repository,
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $id = ({{primaryKeyPhpType}}) $this->getRequest()->getParam('{{primaryKey}}');
        if ($id) {
            try {
                $this->repository->deleteById($id);
                $this->messageManager->addSuccessMessage(__('The {{label}} was deleted.'));
            } catch (\Exception $e) {
                $this->messageManager->addErrorMessage($e->getMessage());
            }
        }
        return $redirect->setPath('*/*/');
    }
}
