<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Api\V1;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelSearchResultsInterface;

/**
 * Saving or deleting through the repository also cleans the storefront caches that show the label.
 * A save that bypasses it (a direct resource model save) leaves them stale until they expire.
 */
interface LabelRepositoryInterface
{
    /**
     * @param \Nebula\ProductLabel\Api\V1\Data\LabelInterface $label
     * @return \Nebula\ProductLabel\Api\V1\Data\LabelInterface
     * @throws CouldNotSaveException
     */
    public function save(LabelInterface $label): LabelInterface;

    /**
     * @param int $labelId
     * @return \Nebula\ProductLabel\Api\V1\Data\LabelInterface
     * @throws NoSuchEntityException
     */
    public function getById(int $labelId): LabelInterface;

    /**
     * @param \Magento\Framework\Api\SearchCriteriaInterface $searchCriteria
     * @return \Nebula\ProductLabel\Api\V1\Data\LabelSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): LabelSearchResultsInterface;

    /**
     * @param \Nebula\ProductLabel\Api\V1\Data\LabelInterface $label
     * @return void
     * @throws CouldNotDeleteException
     */
    public function delete(LabelInterface $label): void;

    /**
     * @param int $labelId
     * @return void
     * @throws NoSuchEntityException
     * @throws CouldNotDeleteException
     */
    public function deleteById(int $labelId): void;
}
