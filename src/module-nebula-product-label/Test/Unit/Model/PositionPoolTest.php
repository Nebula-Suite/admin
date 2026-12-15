<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Model;

use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\PositionPool;
use PHPUnit\Framework\TestCase;

class PositionPoolTest extends TestCase
{
    public function testARegisteredPositionIsKept(): void
    {
        $pool = new PositionPool(['top-start' => 'Top left', 'middle-center' => 'Centre']);

        self::assertSame('middle-center', $pool->resolve('middle-center'));
        self::assertSame(['top-start', 'middle-center'], $pool->codes());
    }

    /**
     * A label saved while nebula-pro was on keeps its position in the column; with Pro off it has
     * to show somewhere free draws, not in a cell no stylesheet places.
     */
    public function testAPositionNobodyRegistersFallsBackToTheFirstCorner(): void
    {
        $pool = new PositionPool(['top-start' => 'Top left']);

        self::assertSame(LabelInterface::POSITION_TOP_START, $pool->resolve('near-price'));
        self::assertSame('near-price', $pool->label('near-price'));
    }

    public function testTheOptionsFollowRegistrationOrder(): void
    {
        $options = (new PositionPool(['top-end' => 'Top right', 'top-start' => 'Top left']))->toOptionArray();

        self::assertSame(['top-end', 'top-start'], array_column($options, 'value'));
        self::assertSame('Top right', (string) $options[0]['label']);
    }
}
