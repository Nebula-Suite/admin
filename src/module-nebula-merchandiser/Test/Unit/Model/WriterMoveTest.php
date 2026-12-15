<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Nebula\Merchandiser\Model\Assignment\Writer;

/**
 * A move names a rank in the whole category. Only the moved product, and any
 * product it would otherwise tie with, may change position.
 */
class WriterMoveTest extends TestCase
{
    public function testMovingIntoAGapTouchesOnlyTheMovedProduct(): void
    {
        $positions = [1 => 10, 2 => 20, 3 => 30, 4 => 40];

        self::assertSame([1 => 31], Writer::planMoves($positions, [1 => 3]));
    }

    public function testMovingToTheTopSitsBelowTheCurrentTop(): void
    {
        $positions = [1 => 10, 2 => 20, 3 => 30];

        self::assertSame([3 => 9], Writer::planMoves($positions, [3 => 1]));
    }

    public function testNegativePositionsAreKept(): void
    {
        $positions = [1 => -339, 2 => -338, 3 => -337];

        self::assertSame([3 => -340], Writer::planMoves($positions, [3 => 1]));
    }

    public function testAdjacentPositionsPushOnlyTheFollowingTies(): void
    {
        $positions = [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5, 6 => 20];

        self::assertSame([1 => 4, 4 => 5, 5 => 6], Writer::planMoves($positions, [1 => 3]));
    }

    public function testMovingToTheCurrentRankChangesNothing(): void
    {
        self::assertSame([], Writer::planMoves([1 => 5, 2 => 5, 3 => 5], [2 => 2]));
    }

    public function testRankIsClampedToTheCategory(): void
    {
        $positions = [1 => 1, 2 => 2, 3 => 3];

        self::assertSame([1 => 4], Writer::planMoves($positions, [1 => 99]));
        self::assertSame([3 => 0], Writer::planMoves($positions, [3 => 0]));
    }

    public function testAProductOutsideTheCategoryIsIgnored(): void
    {
        self::assertSame([], Writer::planMoves([1 => 1, 2 => 2], [9 => 1]));
    }
}
