<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Account\Enrolment;

use Magento\Customer\Controller\AccountInterface;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;
use Nebula\Passkey\Model\Enrolment\CurrentCustomerStatus;

/**
 * The page a customer is sent to when their website requires a second factor.
 */
class Index extends Action implements AccountInterface, HttpGetActionInterface
{
    /**
     * @param \Magento\Framework\App\Action\Context $context
     * @param \Magento\Framework\View\Result\PageFactory $pageFactory
     * @param \Nebula\Passkey\Model\Enrolment\CurrentCustomerStatus $status
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly CurrentCustomerStatus $status
    ) {
        parent::__construct($context);
    }

    /**
     * Nullable: the customer auth plugin returns null for guests (see Totp/Index.php).
     *
     * @return \Magento\Framework\Controller\ResultInterface|null
     */
    public function execute(): ?ResultInterface
    {
        // Somebody who already complied, or a bookmark after enforcement was switched off, has
        // nothing to do here.
        if (!$this->status->get()->isRequired()) {
            return $this->resultRedirectFactory->create()->setPath('customer/account');
        }

        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set((string) __('Secure your account'));

        return $page;
    }
}
