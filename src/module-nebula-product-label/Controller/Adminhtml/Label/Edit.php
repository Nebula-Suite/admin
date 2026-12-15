<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Controller\Adminhtml\Label;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Nebula\ProductLabel\Api\V1\LabelRepositoryInterface;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_ProductLabel::manage';

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly LabelRepositoryInterface $repository
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $labelId = (int) $this->getRequest()->getParam('label_id');

        if ($labelId > 0) {
            try {
                $this->repository->getById($labelId);
            } catch (NoSuchEntityException) {
                $this->messageManager->addErrorMessage(__('That product label no longer exists.'));

                return $this->resultRedirectFactory->create()->setPath('*/*/index');
            }
        }

        $page = $this->pageFactory->create();
        $page->setActiveMenu(self::ADMIN_RESOURCE);
        $page->getConfig()->getTitle()
            ->prepend((string) ($labelId > 0 ? __('Edit Product Label') : __('New Product Label')));

        return $page;
    }
}
