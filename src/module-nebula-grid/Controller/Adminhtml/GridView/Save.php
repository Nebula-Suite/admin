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
 * Own-preferences admin POST endpoint: creates or updates the current admin
 * user's saved view for a grid. All user-scoping, ownership checks and config
 * validation live in GridViewManager (Task 2) — this controller only reads
 * request params, delegates the save, and rebuilds the refreshed view list
 * for the response. Like NebulaMenu's Pin controller, it carries no
 * ADMIN_RESOURCE and no _isAllowed override: saving your OWN grid views is a
 * personal preference, not an ACL-gated action, so any authenticated admin
 * (the base Magento_Backend::admin resource every admin has) may call it.
 */
class Save extends Action implements HttpPostActionInterface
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
        $name = (string) $this->getRequest()->getParam('name');
        $config = (string) $this->getRequest()->getParam('config');
        $viewIdParam = $this->getRequest()->getParam('view_id');
        $viewId = $viewIdParam !== null && $viewIdParam !== '' ? (int) $viewIdParam : null;

        try {
            $saved = $this->manager->saveForCurrentUser($gridId, $name, $config, $viewId);

            $views = array_map(
                [$this, 'viewToArray'],
                $this->repository->getListForUser($this->manager->currentUserId(), $gridId)
            );

            return $json->setData([
                'ok' => true,
                'view' => $this->viewToArray($saved),
                'views' => $views,
            ]);
        } catch (LocalizedException $e) {
            $this->logger->warning('Nebula GridView/Save validation failed: ' . $e->getMessage(), ['exception' => $e]);

            return $json->setData(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->error('Nebula GridView/Save failed: ' . $e->getMessage(), ['exception' => $e]);

            return $json->setData(['ok' => false, 'error' => (string) __('Could not save the view.')]);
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
