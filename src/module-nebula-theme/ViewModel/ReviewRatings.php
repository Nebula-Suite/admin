<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Review\Model\ResourceModel\Rating\CollectionFactory as RatingCollectionFactory;
use Magento\Review\Model\ResourceModel\Rating\Option\Vote\CollectionFactory as VoteCollectionFactory;
use Magento\Review\Model\ReviewFactory;

/**
 * ViewModel for the `review_ratings` snippet. Mirrors the stock
 * {@see \Magento\Review\Block\Adminhtml\Rating\Detailed} block: the active
 * product ratings applicable to the review's stores, each with its 1..5 options
 * and the option currently voted for this review. The snippet renders these as
 * `ratings[<ratingId>]` star radios that post to the stock save controller.
 */
class ReviewRatings implements ArgumentInterface
{
    public function __construct(
        private readonly ReviewFactory $reviewFactory,
        private readonly RatingCollectionFactory $ratingsFactory,
        private readonly VoteCollectionFactory $votesFactory
    ) {
    }

    /**
     * @return array<int, array{ratingId: int, code: string, options: array<int, array{id: int, value: int, selected: bool}>}>
     */
    public function getRatings(int $reviewId): array
    {
        if ($reviewId <= 0) {
            return [];
        }

        $review = $this->reviewFactory->create()->load($reviewId);
        if (!$review->getId()) {
            return [];
        }

        $stores = array_diff($review->getStores() ?: [], [0]);

        $ratings = $this->ratingsFactory->create()
            ->addEntityFilter('product')
            ->setStoreFilter($stores)
            ->setActiveFilter(true)
            ->setPositionOrder()
            ->load()
            ->addOptionToItems();

        $votes = $this->votesFactory->create()
            ->setReviewFilter($reviewId)
            ->addOptionInfo()
            ->load()
            ->addRatingOptions();

        $selected = [];
        foreach ($votes as $vote) {
            $selected[(int) $vote->getOptionId()] = true;
        }

        $result = [];
        foreach ($ratings as $rating) {
            $options = $rating->getRatingOptions() ?: $rating->getOptions() ?: [];
            $rows = [];
            foreach ($options as $option) {
                $rows[] = [
                    'id' => (int) $option->getId(),
                    'value' => (int) $option->getValue(),
                    'selected' => isset($selected[(int) $option->getId()]),
                ];
            }
            usort($rows, static fn (array $a, array $b): int => $a['value'] <=> $b['value']);

            $result[] = [
                'ratingId' => (int) $rating->getId(),
                'code' => (string) $rating->getRatingCode(),
                'options' => $rows,
            ];
        }

        return $result;
    }
}
