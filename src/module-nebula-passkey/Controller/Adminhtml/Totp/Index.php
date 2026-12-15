<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Totp;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

/**
 * "Two-step verification" under Permissions, beside My Passkeys.
 *
 * A plain action rather than one of the AbstractTwoStepAction family: it writes nothing, so it
 * needs neither the administrator's id nor the facade, and taking them would say it might.
 */
class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = AbstractTwoStepAction::ADMIN_RESOURCE;

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): Page
    {
        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->prepend((string) __('Two-step verification'));

        return $page;
    }
}
