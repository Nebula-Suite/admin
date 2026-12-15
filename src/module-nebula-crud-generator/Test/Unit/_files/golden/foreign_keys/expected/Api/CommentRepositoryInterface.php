<?php

declare(strict_types=1);

namespace Vendor\Module\Api;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;
use Vendor\Module\Api\Data\CommentInterface;
use Vendor\Module\Api\Data\CommentSearchResultsInterface;

interface CommentRepositoryInterface
{
    public function save(CommentInterface $comment): CommentInterface;

    public function getById(int $id): CommentInterface;

    /**
     * @return CommentSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $searchCriteria): SearchResultsInterface;

    public function delete(CommentInterface $comment): bool;

    public function deleteById(int $id): bool;
}
