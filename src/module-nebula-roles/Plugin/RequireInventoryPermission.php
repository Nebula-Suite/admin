<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Controller\Adminhtml\Product\Action\Attribute\Save as MassAttributeSave;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Message\ManagerInterface;
use Nebula\Roles\Model\StockValues;

/**
 * Asks for the inventory permission on Magento's own mass actions that write stock.
 */
class RequireInventoryPermission
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ManagerInterface $messageManager,
        private readonly RedirectFactory $redirectFactory
    ) {
    }

    /**
     * @param ActionInterface $subject
     * @param callable $proceed
     * @return mixed
     */
    public function aroundExecute(ActionInterface $subject, callable $proceed): mixed
    {
        // The mass attribute update writes stock only when it carries inventory fields.
        $writesStock = !$subject instanceof MassAttributeSave
            || !empty($subject->getRequest()->getParam('inventory'));

        if (!$writesStock || $this->authorization->isAllowed(StockValues::RESOURCE)) {
            return $proceed();
        }

        $this->messageManager->addErrorMessage(
            (string) __('Your role does not allow changing product inventory. Nothing was changed.')
        );

        return $this->redirectFactory->create()->setPath('catalog/product/index');
    }
}
