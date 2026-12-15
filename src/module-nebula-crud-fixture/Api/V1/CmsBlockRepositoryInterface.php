<?php

declare(strict_types=1);

namespace Nebula\CrudFixture\Api\V1;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;
use Nebula\CrudFixture\Api\V1\Data\CmsBlockInterface;
use Nebula\CrudFixture\Api\V1\Data\CmsBlockSearchResultsInterface;

interface CmsBlockRepositoryInterface
{
    public function save(CmsBlockInterface $cmsBlock): CmsBlockInterface;

    public function getById(int $id): CmsBlockInterface;

    /**
     * @return CmsBlockSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface;

    public function delete(CmsBlockInterface $cmsBlock): bool;

    public function deleteById(int $id): bool;
}
