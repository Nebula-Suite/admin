<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelSearchResultsInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelSearchResultsInterfaceFactory;
use Nebula\ProductLabel\Api\V1\LabelRepositoryInterface;
use Nebula\ProductLabel\Model\Cache\LabelCacheCleaner;
use Nebula\ProductLabel\Model\ResourceModel\Label as LabelResource;
use Nebula\ProductLabel\Model\ResourceModel\Label\CollectionFactory;

class LabelRepository implements LabelRepositoryInterface
{
    public function __construct(
        private readonly LabelResource $resource,
        private readonly LabelFactory $labelFactory,
        private readonly CollectionFactory $collectionFactory,
        private readonly LabelSearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor,
        private readonly LabelCacheCleaner $cacheCleaner
    ) {
    }

    /**
     * The storefront showed the label as it was before this save, so both the old and the new state
     * decide which caches go: a manual label moved off a product must leave that product's pages too.
     */
    public function save(LabelInterface $label): LabelInterface
    {
        $before = $label->getLabelId() !== null ? $this->storedState((int) $label->getLabelId()) : null;

        try {
            /** @var Label $label */
            $this->resource->save($label);
        } catch (\Exception $e) {
            throw new CouldNotSaveException(
                new Phrase('Could not save the product label: %1', [$e->getMessage()]),
                $e
            );
        }

        $this->cacheCleaner->afterChange($before, $this->storedState((int) $label->getLabelId()));

        return $label;
    }

    public function getById(int $labelId): LabelInterface
    {
        $label = $this->labelFactory->create();
        $this->resource->load($label, $labelId);

        if ($label->getId() === null) {
            throw new NoSuchEntityException(
                new Phrase('No product label exists with ID "%1".', [$labelId])
            );
        }

        return $label;
    }

    public function getList(SearchCriteriaInterface $searchCriteria): LabelSearchResultsInterface
    {
        $collection = $this->collectionFactory->create();
        $this->collectionProcessor->process($searchCriteria, $collection);

        /** @var LabelInterface[] $items */
        $items = $collection->getItems();

        $results = $this->searchResultsFactory->create();
        $results->setSearchCriteria($searchCriteria);
        $results->setItems($items);
        $results->setTotalCount($collection->getSize());

        return $results;
    }

    public function delete(LabelInterface $label): void
    {
        $before = $this->storedState((int) $label->getLabelId());

        try {
            /** @var Label $label */
            $this->resource->delete($label);
        } catch (\Exception $e) {
            throw new CouldNotDeleteException(
                new Phrase('Could not delete the product label: %1', [$e->getMessage()]),
                $e
            );
        }

        $this->cacheCleaner->afterChange($before, null);
    }

    public function deleteById(int $labelId): void
    {
        $this->delete($this->getById($labelId));
    }

    /**
     * What the storefront needs to know about a stored label to find the pages showing it.
     *
     * @param int $labelId
     * @return array{automatic: bool, product_ids: int[]}|null
     */
    private function storedState(int $labelId): ?array
    {
        if ($labelId <= 0) {
            return null;
        }

        $label = $this->labelFactory->create();
        $this->resource->load($label, $labelId);
        if ($label->getId() === null) {
            return null;
        }

        return [
            'automatic' => $label->isAutomatic(),
            'product_ids' => $label->isAutomatic() ? [] : $label->getProductIds(),
        ];
    }
}
