<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Review\Model\ReviewFactory;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads an existing product review into the NebulaForm fields. Field keys match
 * the stock save controller (`review/product/save`, which does
 * `$review->addData($post)->save()` plus the `ratings[<ratingId>]` votes), so
 * the converted form posts to it unchanged. The per-rating star votes are
 * rendered by the `review_ratings` snippet (see ReviewRatings view model); this
 * provider supplies only the flat review fields.
 */
class ReviewFormProvider implements DataProviderInterface
{
    public function __construct(
        private readonly ReviewFactory $reviewFactory
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $reviewId = $params['entityId'] ?? null;

        if ($reviewId === null || $reviewId === '') {
            return [];
        }

        $review = $this->reviewFactory->create()->load((int) $reviewId);

        if (!$review->getId()) {
            return [];
        }

        return [
            'id' => $review->getId(),
            'status_id' => (string) $review->getStatusId(),
            'nickname' => $review->getNickname(),
            'title' => $review->getTitle(),
            'detail' => $review->getDetail(),
            'stores' => $review->getStores(),
        ];
    }
}
