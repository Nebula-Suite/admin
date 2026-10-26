<?php

declare(strict_types=1);

namespace Vendor\Module\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;
use Vendor\Module\Api\Data\CountryInterface;
use Vendor\Module\Api\Data\CountrySearchResultsInterface;

interface CountryRepositoryInterface
{
    public function save(CountryInterface $country): CountryInterface;

    public function getById(string $id): CountryInterface;

    /**
     * @return CountrySearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface;

    public function delete(CountryInterface $country): bool;

    public function deleteById(string $id): bool;
}
