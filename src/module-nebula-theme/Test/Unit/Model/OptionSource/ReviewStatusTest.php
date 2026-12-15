<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\OptionSource;

use Magento\Review\Helper\Data as ReviewHelper;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\OptionSource\ReviewStatus;

/**
 * Pins that the ReviewStatus option source delegates to the vendor helper, so
 * the alias `magento.review.status` yields the canonical Approved / Pending /
 * Not Approved set for both the grid filter and the massaction select.
 */
class ReviewStatusTest extends TestCase
{
    public function testToOptionArrayDelegatesToHelper(): void
    {
        $options = [
            ['value' => 1, 'label' => 'Approved'],
            ['value' => 2, 'label' => 'Pending'],
            ['value' => 3, 'label' => 'Not Approved'],
        ];

        $helper = $this->createMock(ReviewHelper::class);
        $helper->expects($this->once())
            ->method('getReviewStatusesOptionArray')
            ->willReturn($options);

        $source = new ReviewStatus($helper);

        $this->assertSame($options, $source->toOptionArray());
    }
}
