<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageSearchResultsInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageSearchResultsInterfaceFactory;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\ResourceModel\LandingPage as LandingPageResource;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;

class LandingPageRepository implements LandingPageRepositoryInterface
{
    public function __construct(
        private readonly LandingPageResource $resource,
        private readonly LandingPageFactory $pageFactory,
        private readonly CollectionFactory $collectionFactory,
        private readonly LandingPageSearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor
    ) {
    }

    public function save(LandingPageInterface $page): LandingPageInterface
    {
        try {
            /** @var LandingPage $page */
            $this->resource->save($page);
        } catch (\Exception $e) {
            throw new CouldNotSaveException(
                new Phrase('Could not save the landing page: %1', [$e->getMessage()]),
                $e
            );
        }

        return $page;
    }

    public function getById(int $pageId): LandingPageInterface
    {
        $page = $this->pageFactory->create();
        $this->resource->load($page, $pageId);

        if ($page->getId() === null) {
            throw new NoSuchEntityException(
                new Phrase('No landing page exists with ID "%1".', [$pageId])
            );
        }

        return $page;
    }

    public function getByUrlKey(string $urlKey, int $storeId): ?LandingPageInterface
    {
        $pageId = $this->resource->findOtherPageUsingKey($urlKey, $storeId, 0);
        if ($pageId === null) {
            return null;
        }

        $page = $this->pageFactory->create();
        $this->resource->load($page, $pageId);
        if ($page->getId() === null) {
            return null;
        }

        // A store view key row can outlive the page's assignment to that store view.
        $storeIds = array_map('intval', $page->getStoreIds());

        return array_intersect([0, $storeId], $storeIds) !== [] ? $page : null;
    }

    public function getList(SearchCriteriaInterface $searchCriteria): LandingPageSearchResultsInterface
    {
        $collection = $this->collectionFactory->create();
        $this->collectionProcessor->process($searchCriteria, $collection);

        /** @var LandingPageInterface[] $items */
        $items = $collection->getItems();

        $results = $this->searchResultsFactory->create();
        $results->setSearchCriteria($searchCriteria);
        $results->setItems($items);
        $results->setTotalCount($collection->getSize());

        return $results;
    }

    public function delete(LandingPageInterface $page): void
    {
        try {
            /** @var LandingPage $page */
            $this->resource->delete($page);
        } catch (\Exception $e) {
            throw new CouldNotDeleteException(
                new Phrase('Could not delete the landing page: %1', [$e->getMessage()]),
                $e
            );
        }
    }

    public function deleteById(int $pageId): void
    {
        $this->delete($this->getById($pageId));
    }
}
