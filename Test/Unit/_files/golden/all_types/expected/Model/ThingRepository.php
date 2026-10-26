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
use Vendor\Module\Api\ThingRepositoryInterface;
use Vendor\Module\Api\Data\ThingInterface;
use Vendor\Module\Api\Data\ThingSearchResultsInterface;
use Vendor\Module\Model\ResourceModel\Thing as ThingResource;
use Vendor\Module\Model\ResourceModel\Thing\CollectionFactory;

class ThingRepository implements ThingRepositoryInterface
{
    public function __construct(
        private readonly ThingResource $resource,
        private readonly ThingFactory $factory,
        private readonly CollectionFactory $collectionFactory,
        private readonly SearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor,
    ) {
    }

    public function save(ThingInterface $thing): ThingInterface
    {
        try {
            $this->resource->save($thing);
        } catch (\Exception $e) {
            throw new CouldNotSaveException(__('Could not save the entity: %1', $e->getMessage()));
        }
        return $thing;
    }

    public function getById(int $id): ThingInterface
    {
        $thing = $this->factory->create();
        $this->resource->load($thing, $id);
        if (!$thing->getId()) {
            throw new NoSuchEntityException(__('The entity with id "%1" does not exist.', $id));
        }
        return $thing;
    }

    /**
     * @return ThingSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface
    {
        $collection = $this->collectionFactory->create();
        $this->collectionProcessor->process($searchCriteria, $collection);

        /** @var ThingSearchResultsInterface $results */
        $results = $this->searchResultsFactory->create();
        $results->setSearchCriteria($searchCriteria);
        $results->setItems($collection->getItems());
        $results->setTotalCount($collection->getSize());
        return $results;
    }

    public function delete(ThingInterface $thing): bool
    {
        try {
            $this->resource->delete($thing);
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
