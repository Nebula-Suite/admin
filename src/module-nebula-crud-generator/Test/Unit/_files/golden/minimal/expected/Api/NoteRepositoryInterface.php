<?php

declare(strict_types=1);

namespace Vendor\Module\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;
use Vendor\Module\Api\Data\NoteInterface;
use Vendor\Module\Api\Data\NoteSearchResultsInterface;

interface NoteRepositoryInterface
{
    public function save(NoteInterface $note): NoteInterface;

    public function getById(int $id): NoteInterface;

    /**
     * @return NoteSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface;

    public function delete(NoteInterface $note): bool;

    public function deleteById(int $id): bool;
}
