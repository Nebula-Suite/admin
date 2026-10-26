<?php

declare(strict_types=1);

namespace Vendor\Module\Controller\Adminhtml\Banner;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Vendor\Module\Api\BannerRepositoryInterface;

class MassDelete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Vendor_Module::banner';

    public function __construct(
        Context $context,
        private readonly BannerRepositoryInterface $repository,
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
                $this->repository->deleteById((int) $id);
                $deleted++;
            } catch (\Exception $e) {
                $this->messageManager->addErrorMessage($e->getMessage());
            }
        }
        if ($deleted) {
            $this->messageManager->addSuccessMessage(__('A total of %1 Banner(s) have been deleted.', $deleted));
        }
        return $redirect->setPath('*/*/');
    }
}
