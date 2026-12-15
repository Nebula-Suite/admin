<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Model;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\ProductLabel\Model\StoreTime;
use PHPUnit\Framework\TestCase;

class StoreTimeTest extends TestCase
{
    private StoreTime $storeTime;

    protected function setUp(): void
    {
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturnCallback(
            static fn (?string $scopeType = null, $scopeCode = null): string => (string) $scopeCode === '2' ? 'America/New_York' : 'Europe/Amsterdam'
        );
        $timezone->method('date')->willReturnCallback(
            static fn ($date): \DateTime => new \DateTime((string) $date, new \DateTimeZone('Europe/Amsterdam'))
        );

        $this->storeTime = new StoreTime($timezone);
    }

    public function testTheDefaultZoneAppliesWhenAllStoreViewsAreSelected(): void
    {
        self::assertSame('2026-11-27 08:00:00', $this->storeTime->toUtc('2026-11-27 09:00', 'Show From', [0]));
        self::assertSame('2026-11-27 08:00:00', $this->storeTime->toUtc('2026-11-27 09:00', 'Show From'));
    }

    public function testTheStoreViewZoneAppliesToWhatTheMerchantTypes(): void
    {
        self::assertSame('2026-11-27 14:00:00', $this->storeTime->toUtc('2026-11-27 09:00', 'Show From', [2]));
    }

    public function testALocaleDatePostedForAStoreViewIsReadInThatZone(): void
    {
        self::assertSame('2026-11-27 14:00:00', $this->storeTime->toUtc('2026-11-27T09:00', 'Show From', [2]));
    }

    public function testTheFormShowsStoreTimeInTheStoreViewZone(): void
    {
        self::assertSame('2026-11-27 09:00:00', $this->storeTime->toStoreTime('2026-11-27 14:00:00', [2]));
        self::assertSame('2026-11-27 15:00:00', $this->storeTime->toStoreTime('2026-11-27 14:00:00'));
    }
}
