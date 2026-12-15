<?php

declare(strict_types=1);

namespace Vendor\Module\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;
use Vendor\Module\Api\Data\WidgetInterface;
use Vendor\Module\Api\Data\WidgetSearchResultsInterface;

interface WidgetRepositoryInterface
{
    public function save(WidgetInterface $widget): WidgetInterface;

    public function getById(int $id): WidgetInterface;

    /**
     * @return WidgetSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface;

    public function delete(WidgetInterface $widget): bool;

    public function deleteById(int $id): bool;
}
