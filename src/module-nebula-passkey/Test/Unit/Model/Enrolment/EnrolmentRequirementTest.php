<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Enrolment;

use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;
use Nebula\Passkey\Model\Enrolment\EnrolmentConfig;
use Nebula\Passkey\Model\Enrolment\EnrolmentRequirement;
use Nebula\Passkey\Model\Enrolment\GraceClock;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use PHPUnit\Framework\TestCase;

/**
 * Whether a signed-in customer must enrol a second factor before going anywhere.
 *
 * Tested apart from the observer because both wrong answers hurt: a false "required" locks a
 * customer out of a shop they have every right to use, a false "not required" makes the merchant's
 * setting decorative.
 */
class EnrolmentRequirementTest extends TestCase
{
    private const CUSTOMER = 42;
    private const GROUP = 1;
    private const WEBSITE = 1;
    private const NOW = 1_800_000_000;
    private const DAY = 86400;

    public function testNothingIsRequiredWhileTheSettingIsOff(): void
    {
        $status = $this->requirement(enforced: false)->evaluate(...$this->args());

        $this->assertFalse($status->isRequired());
        $this->assertFalse($status->isInGrace());
    }

    public function testACustomerWithoutAFactorIsBlockedWhenThereIsNoGrace(): void
    {
        $status = $this->requirement(graceDays: 0)->evaluate(...$this->args());

        $this->assertTrue($status->isRequired());
        $this->assertFalse($status->isInGrace());
    }

    public function testAPasskeySatisfiesTheRequirement(): void
    {
        $status = $this->requirement(graceDays: 0, passkeys: 1)->evaluate(...$this->args());

        $this->assertFalse($status->isRequired());
    }

    public function testAConfirmedTotpSatisfiesTheRequirement(): void
    {
        $status = $this->requirement(graceDays: 0, totp: true)->evaluate(...$this->args());

        $this->assertFalse($status->isRequired());
    }

    public function testAnExemptGroupIsNeverAsked(): void
    {
        $status = $this->requirement(graceDays: 0, exemptGroups: [self::GROUP])
            ->evaluate(...$this->args());

        $this->assertFalse($status->isRequired());
    }

    public function testTheGraceWindowRunsFromTheFirstEnforcedVisit(): void
    {
        $status = $this->requirement(graceDays: 14, graceStartedAt: self::NOW - 3 * self::DAY)
            ->evaluate(...$this->args());

        $this->assertTrue($status->isRequired());
        $this->assertTrue($status->isInGrace());
        $this->assertSame(11, $status->daysLeft(self::NOW));
    }

    public function testTheLastPartialDayStillCountsAsADayLeft(): void
    {
        $status = $this->requirement(graceDays: 14, graceStartedAt: self::NOW - 14 * self::DAY + 60)
            ->evaluate(...$this->args());

        $this->assertTrue($status->isInGrace());
        $this->assertSame(1, $status->daysLeft(self::NOW));
    }

    public function testEnrolmentBlocksOnceTheGraceWindowHasPassed(): void
    {
        $status = $this->requirement(graceDays: 14, graceStartedAt: self::NOW - 14 * self::DAY)
            ->evaluate(...$this->args());

        $this->assertTrue($status->isRequired());
        $this->assertFalse($status->isInGrace());
    }

    /**
     * The grace clock is only started for somebody it applies to. Starting it for a customer who
     * already has a factor, or while the setting is off, would spend their grace before it exists.
     */
    public function testTheGraceClockIsNotStartedForACustomerWhoNeedsNoEnrolment(): void
    {
        $clock = $this->createMock(GraceClock::class);
        $clock->expects($this->never())->method('startedAt');

        $this->requirement(graceDays: 14, passkeys: 1, clock: $clock)->evaluate(...$this->args());
        $this->requirement(enforced: false, graceDays: 14, clock: $clock)->evaluate(...$this->args());
    }

    /**
     * @return array{int, int, int, int}
     */
    private function args(): array
    {
        return [self::CUSTOMER, self::GROUP, self::WEBSITE, self::NOW];
    }

    /**
     * @param array<int, int> $exemptGroups
     */
    private function requirement(
        bool $enforced = true,
        int $graceDays = 14,
        array $exemptGroups = [],
        int $passkeys = 0,
        bool $totp = false,
        int $graceStartedAt = self::NOW,
        ?GraceClock $clock = null
    ): EnrolmentRequirement {
        $config = $this->createStub(EnrolmentConfig::class);
        $config->method('isEnforced')->willReturn($enforced);
        $config->method('getGraceDays')->willReturn($graceDays);
        $config->method('getExemptGroupIds')->willReturn($exemptGroups);

        $credentials = $this->createStub(CustomerCredentialRepositoryInterface::class);
        $credentials->method('countByCustomerId')->willReturn($passkeys);

        $secrets = $this->createStub(TotpSecretStorage::class);
        $secrets->method('isConfirmed')->willReturn($totp);

        if ($clock === null) {
            $clock = $this->createStub(GraceClock::class);
            $clock->method('startedAt')->willReturn($graceStartedAt);
        }

        return new EnrolmentRequirement($config, $credentials, $secrets, $clock);
    }
}
