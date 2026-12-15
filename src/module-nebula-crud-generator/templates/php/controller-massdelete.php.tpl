<?php

declare(strict_types=1);

namespace {{namespace}}\Controller\Adminhtml\{{entity}};

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use {{namespace}}\Api\{{entity}}RepositoryInterface;

class MassDelete extends Action implements HttpPostActionInterface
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
        $ids = (array) $this->getRequest()->getParam('ids', []);
        $deleted = 0;
        foreach ($ids as $id) {
            try {
                $this->repository->deleteById(({{primaryKeyPhpType}}) $id);
                $deleted++;
            } catch (\Exception $e) {
                $this->messageManager->addErrorMessage($e->getMessage());
            }
        }
        if ($deleted) {
            $this->messageManager->addSuccessMessage(__('A total of %1 {{label}}(s) have been deleted.', $deleted));
        }
        return $redirect->setPath('*/*/');
    }
}
