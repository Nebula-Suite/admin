<?php

declare(strict_types=1);

namespace Nebula\Upgrade\Controller\Adminhtml\Features;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\View\Result\Page;
use Nebula\Upgrade\Model\Upsell;

/**
 * The "Free vs Pro" catalogue screen.
 *
 * With the master switch off the page is a 404 rather than an empty page: a reseller who suppressed
 * every Pro prompt should not have a URL left that still advertises Pro to anyone who guesses it.
 */
class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_Upgrade::features';

    public function __construct(
        Context $context,
        private readonly Upsell $upsell
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        if (!$this->upsell->isMarketingEnabled()) {
            /** @var Forward $forward */
            $forward = $this->resultFactory->create(ResultFactory::TYPE_FORWARD);

            return $forward->forward('noroute');
        }

        /** @var Page $page */
        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->setActiveMenu('Nebula_Upgrade::features');
        $page->getConfig()->getTitle()->prepend((string) __('Free vs Pro'));

        return $page;
    }
}
