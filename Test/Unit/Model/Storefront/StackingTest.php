<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Model\Storefront;

use Nebula\ProductLabel\Model\Storefront\Stacking;
use PHPUnit\Framework\TestCase;

class StackingTest extends TestCase
{
    public function testEachCornerStacksHighestPriorityFirstAndKeepsItsMaximum(): void
    {
        $stacked = (new Stacking())->stack([
            ['label_id' => 1, 'position' => 'top-start', 'priority' => 1],
            ['label_id' => 2, 'position' => 'top-start', 'priority' => 5],
            ['label_id' => 3, 'position' => 'top-start', 'priority' => 3],
            ['label_id' => 4, 'position' => 'bottom-end', 'priority' => 0],
        ], 2);

        self::assertSame([2, 3], array_column($stacked['top-start'], 'label_id'));
        self::assertSame([4], array_column($stacked['bottom-end'], 'label_id'));
    }

    public function testEqualPrioritiesKeepTheirOrder(): void
    {
        $stacked = (new Stacking())->stack([
            ['label_id' => 1, 'position' => 'top-end', 'priority' => 0],
            ['label_id' => 2, 'position' => 'top-end', 'priority' => 0],
        ], 5);

        self::assertSame([1, 2], array_column($stacked['top-end'], 'label_id'));
    }

    public function testACornerAlwaysShowsAtLeastOne(): void
    {
        $stacked = (new Stacking())->stack([['label_id' => 1, 'position' => 'top-end', 'priority' => 0]], 0);

        self::assertCount(1, $stacked['top-end']);
    }

    public function testTheFlatListKeepsEachCornerTogether(): void
    {
        $flat = (new Stacking())->stackFlat([
            ['label_id' => 1, 'position' => 'top-start', 'priority' => 0],
            ['label_id' => 2, 'position' => 'bottom-end', 'priority' => 0],
            ['label_id' => 3, 'position' => 'top-start', 'priority' => 9],
        ], 2);

        self::assertSame([3, 1, 2], array_column($flat, 'label_id'));
    }
}
