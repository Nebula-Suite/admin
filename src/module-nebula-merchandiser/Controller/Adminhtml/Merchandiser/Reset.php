<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Controller\Adminhtml\Merchandiser;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Nebula\Merchandiser\Model\Assignment\Writer;

/**
 * Drop a store view's own product order. `nebula/merchandiser/reset`.
 *
 * A form post and a redirect rather than a JSON endpoint: resetting changes
 * which order the whole page is showing, the switcher's marker included, so the
 * page is rendered again from the server rather than patched in place.
 */
class Reset extends Action implements HttpPostActionInterface
{
    /**
     * The resource that already guards editing a category, as on every other
     * merchandiser action.
     */
    public const ADMIN_RESOURCE = 'Magento_Catalog::categories';

    public function __construct(
        Context $context,
        private readonly Writer $writer,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $categoryId = max(0, (int) $this->getRequest()->getParam('category_id'));
        $storeId = max(0, (int) $this->getRequest()->getParam('store'));

        try {
            $this->writer->resetStoreOrder($categoryId, $storeId);
            $this->messageManager->addSuccessMessage(
                (string) __('This store view shows the default product order again.')
            );
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->error('Nebula merchandiser: ' . static::class . ' failed', ['exception' => $e]);
            $this->messageManager->addErrorMessage(
                (string) __('Something went wrong. The details are in the exception log.')
            );
        }

        return $this->resultRedirectFactory->create()->setPath(
            'nebula/merchandiser/index',
            ['id' => $categoryId, 'store' => $storeId]
        );
    }
}
