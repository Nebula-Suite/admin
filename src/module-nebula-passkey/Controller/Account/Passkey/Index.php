<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Account\Passkey;

use Magento\Customer\Controller\AccountInterface;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

/**
 * "My Passkeys" under the customer account.
 *
 * Implements AccountInterface, which is the marker Magento's customer authentication plugin looks
 * for. Without it the page renders for anybody: a guest would see an empty list, and a shared
 * browser would show whatever the previous session left behind.
 *
 * Nothing marks the sidebar link active here. `Magento\Framework\View\Element\Html\Link\Current`
 * compares its own configured path against the current request and decides for itself, so calling
 * setActive() on the navigation block would be a second, drifting opinion about the same thing.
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
        $page->getConfig()->getTitle()->set((string) __('My Passkeys'));

        return $page;
    }
}
