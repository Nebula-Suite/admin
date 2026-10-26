<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\OptionSource;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Review\Helper\Data as ReviewHelper;

/**
 * Review status option source (Approved / Pending / Not Approved).
 *
 * Wraps {@see ReviewHelper::getReviewStatusesOptionArray()} so the review
 * status set is available under the Nebula alias `magento.review.status` for
 * both the status column filter and the "Update Status" massaction's
 * additional select. Bound in both the OptionSourceRegistry and the
 * FilterOptionSourceRegistry (see NebulaTheme/etc/di.xml).
 */
class ReviewStatus implements OptionSourceInterface
{
    public function __construct(
        private readonly ReviewHelper $reviewHelper
    ) {
    }

    /**
     * @return array<int, array{value: int|string, label: \Magento\Framework\Phrase|string}>
     */
    public function toOptionArray(): array
    {
        return $this->reviewHelper->getReviewStatusesOptionArray();
    }
}
