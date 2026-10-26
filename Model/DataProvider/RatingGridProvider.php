<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Review\Model\ResourceModel\Rating\Grid\CollectionFactory;
use Nebula\Component\Api\V1\GridDataProviderInterface;
use Nebula\Grid\Model\DataProvider\GridRequestApplier;

/**
 * Grid data for the review ratings listing.
 *
 * Uses the same grid collection core does, which joins the store-scoped title
 * so `rating_code` is the label an admin recognises rather than the raw code.
 */
class RatingGridProvider implements GridDataProviderInterface
{
    /** Columns the grid may sort by, so a crafted request cannot order by anything else. */
    private const SORTABLE = ['rating_id', 'rating_code', 'position', 'is_active'];

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly GridRequestApplier $applier
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array{items: array<int, array<string, mixed>>, totalCount: int}
     */
    public function getData(array $config, array $params = []): array
    {
        $collection = $this->collectionFactory->create();
        $columns = $config['columns'] ?? [];

        foreach ((array) ($params['filters'] ?? []) as $field => $value) {
            if ($value === '' || $value === null || !isset($columns[$field])) {
                continue;
            }

            $filterType = $columns[$field]['filter'] ?? 'text';
            if ($filterType === 'select') {
                $collection->addFieldToFilter($field, $value);
                continue;
            }

            $collection->addFieldToFilter($field, ['like' => '%' . $value . '%']);
        }

        $search = trim((string) ($params['search'] ?? ''));
        if ($search !== '') {
            $collection->addFieldToFilter('rating_code', ['like' => '%' . $search . '%']);
        }

        $sort = (string) ($params['sort'] ?? '');
        $sortDir = strtoupper((string) ($params['sortDir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        if (in_array($sort, self::SORTABLE, true)) {
            $collection->setOrder($sort, $sortDir);
        }

        $totalCount = (int) $collection->getSize();

        $this->applier->applyPaging($collection, $params);

        $items = [];
        foreach ($collection as $rating) {
            $items[] = $rating->getData();
        }

        return [
            'items' => $items,
            'totalCount' => $totalCount,
        ];
    }
}
