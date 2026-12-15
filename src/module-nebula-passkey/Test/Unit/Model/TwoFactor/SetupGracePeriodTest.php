<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\TwoFactor;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\TwoFactor\SetupGracePeriod;

/**
 * The window a new administrator has before a second factor is required, counted from creation.
 */
class SetupGracePeriodTest extends TestCase
{
    private const CREATED = '2026-11-18 09:00:00';

    /**
     * `admin_user.created` is UTC whatever the server's zone, so 09:00 is 09:00 UTC.
     */
    private const CREATED_TS = 1794992400;

    private const HOUR = 3600;

    public function testTheWindowEndsTheConfiguredNumberOfHoursAfterCreation(): void
    {
        $this->assertSame(self::CREATED_TS + 24 * self::HOUR, $this->period('24')->endsAt(self::CREATED));
    }

    public function testCreationIsReadAsUtcRegardlessOfTheDefaultTimezone(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Amsterdam');

        try {
            $this->assertSame(self::CREATED_TS + self::HOUR, $this->period('1')->endsAt(self::CREATED));
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function testTimeLeftCountsDownFromCreation(): void
    {
        $period = $this->period('24');

        $this->assertSame(24 * self::HOUR, $period->secondsLeft(self::CREATED, self::CREATED_TS));
        $this->assertSame(14 * self::HOUR, $period->secondsLeft(self::CREATED, self::CREATED_TS + 10 * self::HOUR));
    }

    public function testTheLastSecondIsStillInsideTheWindow(): void
    {
        $this->assertSame(1, $this->period('24')->secondsLeft(self::CREATED, self::CREATED_TS + 24 * self::HOUR - 1));
    }

    public function testTheWindowIsClosedAtTheExactEnd(): void
    {
        $this->assertSame(0, $this->period('24')->secondsLeft(self::CREATED, self::CREATED_TS + 24 * self::HOUR));
    }

    public function testTheWindowStaysClosedLongAfterTheEnd(): void
    {
        $this->assertSame(0, $this->period('24')->secondsLeft(self::CREATED, self::CREATED_TS + 400 * self::HOUR));
    }

    /**
     * 0 is "block at once", including in the very second the account was created.
     */
    public function testZeroHoursMeansThereIsNoWindowAtAll(): void
    {
        $period = $this->period('0');

        $this->assertSame(0, $period->endsAt(self::CREATED));
        $this->assertSame(0, $period->secondsLeft(self::CREATED, self::CREATED_TS));
    }

    /**
     * A value that is not a positive whole number must never widen the window.
     */
    public function testAnUnusableSettingReadsAsZero(): void
    {
        foreach (['', '-5', 'abc'] as $value) {
            $this->assertSame(0, $this->period($value)->getHours(), var_export($value, true));
            $this->assertSame(
                0,
                $this->period($value)->secondsLeft(self::CREATED, self::CREATED_TS),
                var_export($value, true)
            );
        }

        $this->assertSame(0, $this->period(null)->getHours());
    }

    /**
     * Without a creation date there is nothing to count from, and the safe answer is no grace.
     */
    public function testAnAccountWithoutAReadableCreationDateGetsNoWindow(): void
    {
        $period = $this->period('24');

        $this->assertSame(0, $period->secondsLeft(null, self::CREATED_TS));
        $this->assertSame(0, $period->secondsLeft('', self::CREATED_TS));
        $this->assertSame(0, $period->secondsLeft('not a date', self::CREATED_TS));
    }

    /**
     * @param string|null $hours
     * @return \Nebula\Passkey\Model\TwoFactor\SetupGracePeriod
     */
    private function period(?string $hours): SetupGracePeriod
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([[SetupGracePeriod::XML_PATH_HOURS, 'default', null, $hours]]);

        return new SetupGracePeriod($config);
    }
}
