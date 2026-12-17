<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\ViewModel;

use Nebula\Core\ViewModel\Brief;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BriefTest extends TestCase
{
    /**
     * @return Brief getTrendBars reads no dependency, so none are built
     */
    private function brief(): Brief
    {
        return (new \ReflectionClass(Brief::class))->newInstanceWithoutConstructor();
    }

    public function testTrendBarsScaleToThePeakAndKeepASliverForZero(): void
    {
        $bars = $this->brief()->getTrendBars([0, 2, 4, 1]);

        self::assertCount(4, $bars);
        self::assertSame(1.5, $bars[0]['height']);
        self::assertEqualsWithDelta(16.0, $bars[1]['height'], 0.001);
        self::assertEqualsWithDelta(Brief::TREND_HEIGHT, $bars[2]['height'], 0.001);
        self::assertEqualsWithDelta(0.0, $bars[2]['y'], 0.001);
        self::assertEqualsWithDelta(3.75, $bars[0]['x'], 0.001);
        self::assertEqualsWithDelta(17.5, $bars[0]['width'], 0.001);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function noChartProvider(): array
    {
        return [
            'missing' => [null],
            'not a list' => ['1,2,3'],
            'one value' => [[5]],
            'all zero' => [[0, 0, 0]],
            'negative only' => [[-1, -2]],
        ];
    }

    /**
     * @param mixed $trend
     */
    #[DataProvider('noChartProvider')]
    public function testTrendBarsDrawNothingWithoutTwoValuesAndOneAboveZero(mixed $trend): void
    {
        self::assertSame([], $this->brief()->getTrendBars($trend));
    }
}
