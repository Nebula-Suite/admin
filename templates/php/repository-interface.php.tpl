<?php

declare(strict_types=1);

namespace {{namespace}}\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;
use {{namespace}}\Api\Data\{{entity}}Interface;
use {{namespace}}\Api\Data\{{entity}}SearchResultsInterface;

interface {{entity}}RepositoryInterface
{
    public function save({{entity}}Interface ${{entityVariable}}): {{entity}}Interface;

    public function getById({{primaryKeyPhpType}} $id): {{entity}}Interface;

    /**
     * @return {{entity}}SearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface;

    public function delete({{entity}}Interface ${{entityVariable}}): bool;

    public function deleteById({{primaryKeyPhpType}} $id): bool;
}
