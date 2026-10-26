<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Account\Totp;

use Magento\Customer\Controller\AccountInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

/**
 * "Two-step verification" under the customer account.
 */
class Index extends Action implements AccountInterface, HttpGetActionInterface
{
    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory
    ) {
        parent::__construct($context);
    }

    // Nullable because Magento\\Customer\\Controller\\Plugin\\Account::aroundExecute returns
    // NOTHING when a guest hits an AccountInterface controller — it sets FLAG_NO_DISPATCH and
    // lets the redirect stand. A non-nullable return type turns that redirect into a TypeError,
    // which is why every stock account controller declares no return type at all.
    public function execute(): ?Page
    {
        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set((string) __('Two-step verification'));

        return $page;
    }
}
