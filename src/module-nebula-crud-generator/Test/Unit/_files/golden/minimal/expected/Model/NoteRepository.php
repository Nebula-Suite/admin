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
use Vendor\Module\Api\NoteRepositoryInterface;
use Vendor\Module\Api\Data\NoteInterface;
use Vendor\Module\Api\Data\NoteSearchResultsInterface;
use Vendor\Module\Model\ResourceModel\Note as NoteResource;
use Vendor\Module\Model\ResourceModel\Note\CollectionFactory;

class NoteRepository implements NoteRepositoryInterface
{
    public function __construct(
        private readonly NoteResource $resource,
        private readonly NoteFactory $factory,
        private readonly CollectionFactory $collectionFactory,
        private readonly SearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor,
    ) {
    }

    public function save(NoteInterface $note): NoteInterface
    {
        try {
            $this->resource->save($note);
        } catch (\Exception $e) {
            throw new CouldNotSaveException(__('Could not save the entity: %1', $e->getMessage()));
        }
        return $note;
    }

    public function getById(int $id): NoteInterface
    {
        $note = $this->factory->create();
        $this->resource->load($note, $id);
        if (!$note->getId()) {
            throw new NoSuchEntityException(__('The entity with id "%1" does not exist.', $id));
        }
        return $note;
    }

    /**
     * @return NoteSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface
    {
        $collection = $this->collectionFactory->create();
        $this->collectionProcessor->process($searchCriteria, $collection);

        /** @var NoteSearchResultsInterface $results */
        $results = $this->searchResultsFactory->create();
        $results->setSearchCriteria($searchCriteria);
        $results->setItems($collection->getItems());
        $results->setTotalCount($collection->getSize());
        return $results;
    }

    public function delete(NoteInterface $note): bool
    {
        try {
            $this->resource->delete($note);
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
