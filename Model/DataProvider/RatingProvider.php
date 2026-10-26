<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Review\Model\RatingFactory;
use Nebula\Component\Api\V1\FormDataProviderInterface;

/**
 * Form data for a review rating.
 *
 * Two things make this more than a getData() passthrough.
 *
 * The per-store titles are not columns on the rating: they live in
 * `rating_store` / `rating_title` and arrive as `rating_codes[storeId]`. The form
 * exposes them through the rating_store_titles snippet, so they are handed over
 * as a keyed array rather than as fields.
 *
 * `stores` always contains 0 (the admin scope) because the save controller adds
 * it back on every save. Leaving it in the value would tick a "store view" that
 * the visibility control does not offer, so it is filtered out on the way in.
 */
class RatingProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly RatingFactory $ratingFactory
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $entityId = (int) ($params['entityId'] ?? 0);

        if ($entityId === 0) {
            // A new rating is active by default, matching what an admin expects
            // after typing a title and pressing save.
            return ['is_active' => '1', 'position' => '0'];
        }

        $rating = $this->ratingFactory->create()->load($entityId);
        if (!$rating->getId()) {
            return [];
        }

        $stores = array_values(array_filter(
            array_map('intval', (array) $rating->getStores()),
            static fn (int $storeId): bool => $storeId !== 0
        ));

        return [
            'id' => (string) $rating->getId(),
            'rating_code' => (string) $rating->getRatingCode(),
            // The resource model's _afterLoad already joins rating_title and
            // sets this, keyed by store id.
            'rating_codes' => (array) ($rating->getRatingCodes() ?? []),
            'stores' => array_map('strval', $stores),
            'is_active' => $rating->getIsActive() ? '1' : '0',
            'position' => (string) (int) $rating->getPosition(),
        ];
    }
}
