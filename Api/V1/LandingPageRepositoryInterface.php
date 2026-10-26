<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Api\V1;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageSearchResultsInterface;

/**
 * Also the REST surface (etc/webapi.xml), so every method keeps a full doc block: web API
 * reflection reads its types from them, not from the signatures.
 */
interface LandingPageRepositoryInterface
{
    /**
     * @param \Nebula\LandingPage\Api\V1\Data\LandingPageInterface $page
     * @return \Nebula\LandingPage\Api\V1\Data\LandingPageInterface
     * @throws CouldNotSaveException
     */
    public function save(LandingPageInterface $page): LandingPageInterface;

    /**
     * @param int $pageId
     * @return \Nebula\LandingPage\Api\V1\Data\LandingPageInterface
     * @throws NoSuchEntityException
     */
    public function getById(int $pageId): LandingPageInterface;

    /**
     * The page routed for a URL key in a store view, or null when nothing claims it there.
     * Store 0 assignment counts as every store view.
     *
     * @param string $urlKey
     * @param int $storeId
     * @return \Nebula\LandingPage\Api\V1\Data\LandingPageInterface|null
     */
    public function getByUrlKey(string $urlKey, int $storeId): ?LandingPageInterface;

    /**
     * @param \Magento\Framework\Api\SearchCriteriaInterface $searchCriteria
     * @return \Nebula\LandingPage\Api\V1\Data\LandingPageSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): LandingPageSearchResultsInterface;

    /**
     * @param \Nebula\LandingPage\Api\V1\Data\LandingPageInterface $page
     * @return void
     * @throws CouldNotDeleteException
     */
    public function delete(LandingPageInterface $page): void;

    /**
     * @param int $pageId
     * @return void
     * @throws NoSuchEntityException
     * @throws CouldNotDeleteException
     */
    public function deleteById(int $pageId): void;
}
