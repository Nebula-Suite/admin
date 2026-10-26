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
use Vendor\Module\Api\CountryRepositoryInterface;
use Vendor\Module\Api\Data\CountryInterface;
use Vendor\Module\Api\Data\CountrySearchResultsInterface;
use Vendor\Module\Model\ResourceModel\Country as CountryResource;
use Vendor\Module\Model\ResourceModel\Country\CollectionFactory;

class CountryRepository implements CountryRepositoryInterface
{
    public function __construct(
        private readonly CountryResource $resource,
        private readonly CountryFactory $factory,
        private readonly CollectionFactory $collectionFactory,
        private readonly SearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor,
    ) {
    }

    public function save(CountryInterface $country): CountryInterface
    {
        try {
            $this->resource->save($country);
        } catch (\Exception $e) {
            throw new CouldNotSaveException(__('Could not save the entity: %1', $e->getMessage()));
        }
        return $country;
    }

    public function getById(string $id): CountryInterface
    {
        $country = $this->factory->create();
        $this->resource->load($country, $id);
        if (!$country->getId()) {
            throw new NoSuchEntityException(__('The entity with id "%1" does not exist.', $id));
        }
        return $country;
    }

    /**
     * @return CountrySearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface
    {
        $collection = $this->collectionFactory->create();
        $this->collectionProcessor->process($searchCriteria, $collection);

        /** @var CountrySearchResultsInterface $results */
        $results = $this->searchResultsFactory->create();
        $results->setSearchCriteria($searchCriteria);
        $results->setItems($collection->getItems());
        $results->setTotalCount($collection->getSize());
        return $results;
    }

    public function delete(CountryInterface $country): bool
    {
        try {
            $this->resource->delete($country);
        } catch (\Exception $e) {
            throw new CouldNotDeleteException(__('Could not delete the entity: %1', $e->getMessage()));
        }
        return true;
    }

    public function deleteById(string $id): bool
    {
        return $this->delete($this->getById($id));
    }
}
