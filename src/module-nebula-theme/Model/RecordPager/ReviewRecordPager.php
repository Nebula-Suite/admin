<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\RecordPager;

use Magento\Review\Helper\Action\Pager;
use Nebula\Form\Api\V1\RecordPagerInterface;

/**
 * Prev/next record pager for the Review edit form, backed by the stock
 * {@see Pager} helper (the review grid stores its current filtered/sorted id
 * order in the session under the "reviews" storage id). This is the review
 * consumer of the generic NebulaForm record pager.
 */
class ReviewRecordPager implements RecordPagerInterface
{
    private const STORAGE_ID = 'reviews';

    public function __construct(
        private readonly Pager $pager
    ) {
    }

    public function getPrevId(string $currentId): ?string
    {
        $this->pager->setStorageId(self::STORAGE_ID);
        $id = $this->pager->getPreviousItemId($currentId);

        return $id !== false ? (string) $id : null;
    }

    public function getNextId(string $currentId): ?string
    {
        $this->pager->setStorageId(self::STORAGE_ID);
        $id = $this->pager->getNextItemId($currentId);

        return $id !== false ? (string) $id : null;
    }
}
