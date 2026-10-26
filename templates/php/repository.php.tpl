<?php

declare(strict_types=1);

namespace {{namespace}}\Model;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;
use Magento\Framework\Api\SearchResultsInterfaceFactory;
use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use {{namespace}}\Api\{{entity}}RepositoryInterface;
use {{namespace}}\Api\Data\{{entity}}Interface;
use {{namespace}}\Api\Data\{{entity}}SearchResultsInterface;
use {{namespace}}\Model\ResourceModel\{{entity}} as {{entity}}Resource;
use {{namespace}}\Model\ResourceModel\{{entity}}\CollectionFactory;

class {{entity}}Repository implements {{entity}}RepositoryInterface
{
    public function __construct(
        private readonly {{entity}}Resource $resource,
        private readonly {{entity}}Factory $factory,
        private readonly CollectionFactory $collectionFactory,
        private readonly SearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor,
    ) {
    }

    public function save({{entity}}Interface ${{entityVariable}}): {{entity}}Interface
    {
        try {
            $this->resource->save(${{entityVariable}});
        } catch (\Exception $e) {
            throw new CouldNotSaveException(__('Could not save the entity: %1', $e->getMessage()));
        }
        return ${{entityVariable}};
    }

    public function getById({{primaryKeyPhpType}} $id): {{entity}}Interface
    {
        ${{entityVariable}} = $this->factory->create();
        $this->resource->load(${{entityVariable}}, $id);
        if (!${{entityVariable}}->getId()) {
            throw new NoSuchEntityException(__('The entity with id "%1" does not exist.', $id));
        }
        return ${{entityVariable}};
    }

    /**
     * @return {{entity}}SearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface
    {
        $collection = $this->collectionFactory->create();
        $this->collectionProcessor->process($searchCriteria, $collection);

        /** @var {{entity}}SearchResultsInterface $results */
        $results = $this->searchResultsFactory->create();
        $results->setSearchCriteria($searchCriteria);
        $results->setItems($collection->getItems());
        $results->setTotalCount($collection->getSize());
        return $results;
    }

    public function delete({{entity}}Interface ${{entityVariable}}): bool
    {
        try {
            $this->resource->delete(${{entityVariable}});
        } catch (\Exception $e) {
            throw new CouldNotDeleteException(__('Could not delete the entity: %1', $e->getMessage()));
        }
        return true;
    }

    public function deleteById({{primaryKeyPhpType}} $id): bool
    {
        return $this->delete($this->getById($id));
    }
}
