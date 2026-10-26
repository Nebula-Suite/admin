<?php

declare(strict_types=1);

namespace Vendor\Module\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;
use Vendor\Module\Api\Data\ThingInterface;
use Vendor\Module\Api\Data\ThingSearchResultsInterface;

interface ThingRepositoryInterface
{
    public function save(ThingInterface $thing): ThingInterface;

    public function getById(int $id): ThingInterface;

    /**
     * @return ThingSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface;

    public function delete(ThingInterface $thing): bool;

    public function deleteById(int $id): bool;
}
