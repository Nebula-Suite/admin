<?php

declare(strict_types=1);

namespace Nebula\Grid\Model;

use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Grid\Api\V1\Data\GridViewInterface;
use Nebula\Grid\Api\V1\GridViewRepositoryInterface;
use Nebula\Grid\Model\ResourceModel\GridView as GridViewResource;
use Nebula\Grid\Model\ResourceModel\GridView\CollectionFactory;

class GridViewRepository implements GridViewRepositoryInterface
{
    public function __construct(
        private readonly GridViewResource $resource,
        private readonly GridViewFactory $factory,
        private readonly CollectionFactory $collectionFactory,
    ) {
    }

    public function save(GridViewInterface $view): GridViewInterface
    {
        try {
            $this->resource->save($view);
        } catch (DuplicateException | AlreadyExistsException $e) {
            // The unique (admin_user_id, grid_id, name) constraint fails as a raw
            // SQLSTATE/constraint-name message at the adapter level (DuplicateException)
            // or, should a resource layer ever pre-check it, AlreadyExistsException.
            // Both get a friendly, name-bearing message instead of leaking SQL to the
            // client toast.
            throw new CouldNotSaveException(
                __('A view named "%1" already exists for this grid.', $view->getName()),
                $e
            );
        } catch (\Exception $e) {
            throw new CouldNotSaveException(__('Could not save the view: %1', $e->getMessage()), $e);
        }
        return $view;
    }

    public function getById(int $viewId): GridViewInterface
    {
        $view = $this->factory->create();
        $this->resource->load($view, $viewId);
        if ($view->getViewId() === null) {
            throw new NoSuchEntityException(__('The view with id "%1" does not exist.', $viewId));
        }
        return $view;
    }

    public function deleteById(int $viewId): void
    {
        $view = $this->getById($viewId);
        $this->resource->delete($view);
    }

    /** @return GridViewInterface[] */
    public function getListForUser(int $adminUserId, string $gridId): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter(GridViewInterface::ADMIN_USER_ID, $adminUserId)
            ->addFieldToFilter(GridViewInterface::GRID_ID, $gridId)
            ->setOrder(GridViewInterface::SORT_ORDER, 'ASC')
            ->setOrder(GridViewInterface::NAME, 'ASC');
        // Collection::getItems() keys by the primary key (view_id), not sequentially;
        // re-index so callers get a plain ordered list as documented (GridViewInterface[]).
        return array_values($collection->getItems());
    }
}
