<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Controller\Adminhtml\Product\Action\Attribute\Save;
use Magento\Framework\Message\ManagerInterface;
use Nebula\Roles\Model\MassUpdateCheck;

/**
 * Magento only queues a mass update, so a refusal in the queue comes after it was reported as accepted.
 */
class RefuseMassUpdateForm
{
    public function __construct(
        private readonly MassUpdateCheck $check,
        private readonly ManagerInterface $messageManager,
        private readonly RedirectFactory $redirectFactory
    ) {
    }

    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $field = $this->check->firstProtected((array) $subject->getRequest()->getParam('attributes', []));

        if ($field === null) {
            return $proceed();
        }

        $this->messageManager->addErrorMessage(
            (string) __('Your role does not allow changing the product field "%1". Nothing was changed.', $field)
        );

        return $this->redirectFactory->create()->setPath('catalog/product/index');
    }
}
