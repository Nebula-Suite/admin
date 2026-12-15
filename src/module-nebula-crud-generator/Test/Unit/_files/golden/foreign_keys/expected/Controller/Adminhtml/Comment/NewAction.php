<?php

declare(strict_types=1);

namespace Vendor\Module\Controller\Adminhtml\Comment;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\ForwardFactory;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;

class NewAction extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Vendor_Module::comment';

    public function __construct(Context $context, private readonly ForwardFactory $resultForwardFactory)
    {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $forward = $this->resultForwardFactory->create();
        return $forward->forward('edit');
    }
}
