<?php

declare(strict_types=1);

namespace Nebula\Grid\Controller\Adminhtml\GridView;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Nebula\Grid\Api\V1\Data\GridViewInterface;
use Nebula\Grid\Api\V1\GridViewRepositoryInterface;
use Nebula\Grid\Model\GridViewManager;

/**
 * Own-preferences admin POST endpoint: sets a saved view as the default for
 * the current admin user on a grid. All user-scoping and ownership checks live
 * in GridViewManager (Task 2) — this controller only reads request params,
 * delegates the setDefault action, and rebuilds the refreshed view list for
 * the response. Like NebulaMenu's Pin controller, it carries no ADMIN_RESOURCE
 * and no _isAllowed override: setting your OWN grid view as default is a
 * personal preference, not an ACL-gated action, so any authenticated admin (the
 * base Magento_Backend::admin resource every admin has) may call it.
 */
class SetDefault extends Action implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly GridViewManager $manager,
        private readonly GridViewRepositoryInterface $repository,
        private readonly JsonFactory $jsonFactory,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $json = $this->jsonFactory->create();

        $gridId = (string) $this->getRequest()->getParam('grid_id');
        $viewIdParam = $this->getRequest()->getParam('view_id');
        $viewId = $viewIdParam !== null && $viewIdParam !== '' ? (int) $viewIdParam : null;

        try {
            if ($viewId === null) {
                throw new LocalizedException(__('View ID is required.'));
            }

            $this->manager->setDefault($viewId);

            $views = array_map(
                [$this, 'viewToArray'],
                $this->repository->getListForUser($this->manager->currentUserId(), $gridId)
            );

            return $json->setData([
                'ok' => true,
                'views' => $views,
            ]);
        } catch (LocalizedException $e) {
            $this->logger->warning('Nebula GridView/SetDefault validation failed: ' . $e->getMessage(), ['exception' => $e]);

            return $json->setData(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->error('Nebula GridView/SetDefault failed: ' . $e->getMessage(), ['exception' => $e]);

            return $json->setData(['ok' => false, 'error' => (string) __('Could not set the default view.')]);
        }
    }

    /**
     * @return array{view_id: int, name: string, is_default: bool, config: string}
     */
    private function viewToArray(GridViewInterface $view): array
    {
        return [
            'view_id' => (int) $view->getViewId(),
            'name' => $view->getName(),
            'is_default' => $view->getIsDefault(),
            'config' => $view->getConfig(),
        ];
    }
}
