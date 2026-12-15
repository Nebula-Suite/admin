<?php

declare(strict_types=1);

namespace Vendor\Module\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;
use Vendor\Module\Api\Data\BannerInterface;
use Vendor\Module\Api\Data\BannerSearchResultsInterface;

interface BannerRepositoryInterface
{
    public function save(BannerInterface $banner): BannerInterface;

    public function getById(int $id): BannerInterface;

    /**
     * @return BannerSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface;

    public function delete(BannerInterface $banner): bool;

    public function deleteById(int $id): bool;
}
