<?php

declare(strict_types=1);

namespace Nebula\CrudFixture\Controller\Adminhtml\CmsBlock;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\PageFactory;
use Magento\Framework\View\Result\Page;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_CrudFixture::cmsblock';

    public function __construct(Context $context, private readonly PageFactory $pageFactory)
    {
        parent::__construct($context);
    }

    public function execute(): Page
    {
        $page = $this->pageFactory->create();
        $page->setActiveMenu('Nebula_CrudFixture::cmsblock');
        $page->getConfig()->getTitle()->prepend(__('Cms Blocks'));
        return $page;
    }
}
