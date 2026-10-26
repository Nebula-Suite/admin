<?php

declare(strict_types=1);

namespace Vendor\Module\Model;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;
use Magento\Framework\Api\SearchResultsInterfaceFactory;
use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Vendor\Module\Api\WidgetRepositoryInterface;
use Vendor\Module\Api\Data\WidgetInterface;
use Vendor\Module\Api\Data\WidgetSearchResultsInterface;
use Vendor\Module\Model\ResourceModel\Widget as WidgetResource;
use Vendor\Module\Model\ResourceModel\Widget\CollectionFactory;

class WidgetRepository implements WidgetRepositoryInterface
{
    public function __construct(
        private readonly WidgetResource $resource,
        private readonly WidgetFactory $factory,
        private readonly CollectionFactory $collectionFactory,
        private readonly SearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor,
    ) {
    }

    public function save(WidgetInterface $widget): WidgetInterface
    {
        try {
            $this->resource->save($widget);
        } catch (\Exception $e) {
            throw new CouldNotSaveException(__('Could not save the entity: %1', $e->getMessage()));
        }
        return $widget;
    }

    public function getById(int $id): WidgetInterface
    {
        $widget = $this->factory->create();
        $this->resource->load($widget, $id);
        if (!$widget->getId()) {
            throw new NoSuchEntityException(__('The entity with id "%1" does not exist.', $id));
        }
        return $widget;
    }

    /**
     * @return WidgetSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface
    {
        $collection = $this->collectionFactory->create();
        $this->collectionProcessor->process($searchCriteria, $collection);

        /** @var WidgetSearchResultsInterface $results */
        $results = $this->searchResultsFactory->create();
        $results->setSearchCriteria($searchCriteria);
        $results->setItems($collection->getItems());
        $results->setTotalCount($collection->getSize());
        return $results;
    }

    public function delete(WidgetInterface $widget): bool
    {
        try {
            $this->resource->delete($widget);
        } catch (\Exception $e) {
            throw new CouldNotDeleteException(__('Could not delete the entity: %1', $e->getMessage()));
        }
        return true;
    }

    public function deleteById(int $id): bool
    {
        return $this->delete($this->getById($id));
    }
}
