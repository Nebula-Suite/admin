<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Framework\Data\Collection;
use Magento\Review\Model\Review;

/**
 * Reviews grid provider for the Pending view (review/product/pending).
 *
 * Mirrors the vendor grid's `usePendingFilter` branch: permanently constrains
 * the collection to pending reviews via `addStatusFilter()`, then reuses the
 * base Reviews preparation (the store-data join). Registered as
 * `grid.review.pending.collection`.
 */
class PendingReviewCollectionProvider extends ReviewCollectionProvider
{
    protected function prepareCollection(
        Collection $collection,
        array $config,
        array $params
    ): Collection {
        if (method_exists($collection, 'addStatusFilter')) {
            $collection->addStatusFilter(Review::STATUS_PENDING);
        }

        return parent::prepareCollection($collection, $config, $params);
    }
}
