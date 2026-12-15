<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Framework\Data\Collection;
use Nebula\Grid\Model\DataProvider\CollectionProvider;

/**
 * Custom provider for the Reviews grid (review/product/index).
 *
 * The vendor grid's `_prepareCollection()` calls `addStoreData()` (joins
 * per-store visibility) which the generic field filter/sort cannot express, so
 * this provider overrides the F4 `prepareCollection()` seam to add it, then
 * delegates request-driven filter/sort/pagination (F3 index resolution) to the
 * parent.
 *
 * Registered as `grid.review.collection`; the collection FQCN is resolved from
 * the JSON `dataSource.config.collection` alias (`review_product.collection`).
 *
 * Store *filtering* is not here. It was, keyed on a `store_id` request filter,
 * and no grid ever sent one: both review definitions call the column
 * `visible_in` and neither declared `store_id`, so the branch could not fire.
 * The definition expresses it instead — `filter_index: "stores"` routes through
 * the collection's own `addAttributeToFilter('stores')`, which calls
 * `setStoreFilter()`. Higher layer, and it is reachable.
 */
class ReviewCollectionProvider extends CollectionProvider
{
    protected function prepareCollection(
        Collection $collection,
        array $config,
        array $params
    ): Collection {
        if (method_exists($collection, 'addStoreData')) {
            $collection->addStoreData();
        }

        return parent::prepareCollection($collection, $config, $params);
    }
}
