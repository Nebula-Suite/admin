<?php

declare(strict_types=1);

namespace Nebula\CrudFixture\Model;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;
use Magento\Framework\Api\SearchResultsInterfaceFactory;
use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\CrudFixture\Api\V1\CmsBlockRepositoryInterface;
use Nebula\CrudFixture\Api\V1\Data\CmsBlockInterface;
use Nebula\CrudFixture\Api\V1\Data\CmsBlockSearchResultsInterface;
use Nebula\CrudFixture\Model\ResourceModel\CmsBlock as CmsBlockResource;
use Nebula\CrudFixture\Model\ResourceModel\CmsBlock\CollectionFactory;

class CmsBlockRepository implements CmsBlockRepositoryInterface
{
    public function __construct(
        private readonly CmsBlockResource $resource,
        private readonly CmsBlockFactory $factory,
        private readonly CollectionFactory $collectionFactory,
        private readonly SearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor,
    ) {
    }

    public function save(CmsBlockInterface $cmsBlock): CmsBlockInterface
    {
        try {
            $this->resource->save($cmsBlock);
        } catch (\Exception $e) {
            throw new CouldNotSaveException(__('Could not save the entity: %1', $e->getMessage()));
        }
        return $cmsBlock;
    }

    public function getById(int $id): CmsBlockInterface
    {
        $cmsBlock = $this->factory->create();
        $this->resource->load($cmsBlock, $id);
        if (!$cmsBlock->getId()) {
            throw new NoSuchEntityException(__('The entity with id "%1" does not exist.', $id));
        }
        return $cmsBlock;
    }

    /**
     * @return CmsBlockSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface
    {
        $collection = $this->collectionFactory->create();
        $this->collectionProcessor->process($searchCriteria, $collection);

        /** @var CmsBlockSearchResultsInterface $results */
        $results = $this->searchResultsFactory->create();
        $results->setSearchCriteria($searchCriteria);
        $results->setItems($collection->getItems());
        $results->setTotalCount($collection->getSize());
        return $results;
    }

    public function delete(CmsBlockInterface $cmsBlock): bool
    {
        try {
            $this->resource->delete($cmsBlock);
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
