<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Model\CampaignTime;

class CampaignTimeTest extends TestCase
{
    private CampaignTime $time;

    protected function setUp(): void
    {
        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn('America/New_York');

        $this->time = new CampaignTime($timezone);
    }

    public function testTheFormShowsTheStoredUtcValueInStoreTime(): void
    {
        self::assertSame('2026-11-26 19:00:00', $this->time->toStoreTime('2026-11-27 00:00:00'));
    }

    public function testAnEmptyColumnShowsAnEmptyField(): void
    {
        self::assertNull($this->time->toStoreTime(null));
        self::assertNull($this->time->toStoreTime(''));
    }

    public function testStoreTimeRoundTripsThroughUtc(): void
    {
        $utc = $this->time->toUtc('2026-11-27 09:15', 'Live From');

        self::assertSame('2026-11-27 14:15:00', $utc);
        self::assertSame('2026-11-27 09:15:00', $this->time->toStoreTime($utc));
    }
}
