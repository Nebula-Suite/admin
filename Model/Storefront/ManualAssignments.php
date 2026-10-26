<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Storefront;

use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\ResourceModel\Label as LabelResource;

/**
 * Which manual labels each product carries, for the products of this request.
 *
 * A listing's product collection is prefetched in one query when it loads
 * (Observer\PrefetchManualLabels), so a card never queries for itself. A product that arrives any
 * other way, the product page's own product for one, costs one query the first time it is asked
 * about. Shared per request through DI.
 */
class ManualAssignments
{
    /** @var array<int, int[]> */
    private array $byProduct = [];

    public function __construct(
        private readonly LabelResource $resource,
        private readonly ActiveLabels $activeLabels
    ) {
    }

    /**
     * @param int[] $productIds
     * @return void
     */
    public function prefetch(array $productIds): void
    {
        $unknown = array_values(array_diff(array_map('intval', $productIds), array_keys($this->byProduct)));
        if ($unknown === []) {
            return;
        }

        $manualIds = $this->activeLabels->idsForSource(LabelInterface::SOURCE_MANUAL);
        $found = $manualIds === [] ? [] : $this->resource->lookupLabelIdsByProduct($unknown, $manualIds);

        foreach ($unknown as $productId) {
            $this->byProduct[$productId] = $found[$productId] ?? [];
        }
    }

    /**
     * @param int $productId
     * @return int[]
     */
    public function labelIdsFor(int $productId): array
    {
        if (!array_key_exists($productId, $this->byProduct)) {
            $this->prefetch([$productId]);
        }

        return $this->byProduct[$productId];
    }
}
