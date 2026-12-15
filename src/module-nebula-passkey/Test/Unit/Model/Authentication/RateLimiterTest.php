<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Authentication;

use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Authentication\RateLimiter;

/**
 * The throttle on the two unauthenticated passkey endpoints.
 *
 * Two things were wrong with it. It counted in the config cache, so `cache:clean config` lifted
 * every lockout and a disabled config cache turned it into a no-op that still returned cleanly
 * (fixed in di.xml, see Model\Cache\Type\PasskeyThrottle). And it wrote the incremented count back
 * with a full fresh TTL, so the window slid forward under a caller who kept knocking: "five per
 * minute" meant "five, then blocked for as long as you keep trying".
 *
 * The oracle for the window is the lifetime argument handed to `save()`. That is the mechanism.
 * Asserting only "the sixth call throws" passes on the sliding version too, because the sixth call
 * throws either way; the difference is what happens on the sixtieth second.
 */
class RateLimiterTest extends TestCase
{
    private const IP = '198.51.100.7';

    /** In-memory stand-in for the cache: value and the lifetime it was written with. */
    private array $entries = [];

    /**
     * The control. Five requests inside the window are the allowance, not an error, or a limiter
     * that threw on the first call would satisfy every other test here.
     */
    public function testAllowsRequestsUpToTheLimit(): void
    {
        $limiter = $this->limiter();

        for ($i = 0; $i < 5; $i++) {
            $limiter->checkOptions(self::IP);
        }

        $this->addToAssertionCount(1);
    }

    public function testRefusesTheRequestAfterTheLimit(): void
    {
        $limiter = $this->limiter();

        for ($i = 0; $i < 5; $i++) {
            $limiter->checkOptions(self::IP);
        }

        $this->expectException(LocalizedException::class);
        $limiter->checkOptions(self::IP);
    }

    /**
     * The fixed-window property, part one: the window's start is carried forward, not re-stamped.
     * A `read()` that always answers "starting now" is the sliding behaviour rewritten.
     */
    public function testTheWindowKeepsItsOriginalStartAcrossWrites(): void
    {
        $limiter = $this->limiter();
        $starts = [];

        for ($i = 0; $i < 5; $i++) {
            $limiter->checkOptions(self::IP);
            $starts[] = json_decode($this->entries[$this->onlyKey()]['value'], true)['startedAt'];
        }

        $this->assertSame(
            [$starts[0]],
            array_values(array_unique($starts)),
            'Every write in one window must carry the start the first write recorded.'
        );
    }

    /**
     * Part two, and the one that catches the original bug: the cache entry has to expire when the
     * window does, never later. Written by ageing the stored window thirty seconds rather than
     * sleeping, so the assertion is on the arithmetic and the test stays fast.
     *
     * The old code passed the full window on every write, so an entry thirty seconds into its life
     * was given another sixty. That is what let a caller knocking every fifty-nine seconds stay
     * blocked indefinitely while a caller who stopped got a clean slate.
     */
    public function testAWriteLateInTheWindowExpiresWithTheWindowAndNotSixtySecondsLater(): void
    {
        $limiter = $this->limiter();
        $limiter->checkOptions(self::IP);

        $key = $this->onlyKey();
        $this->entries[$key]['value'] = json_encode(['count' => 1, 'startedAt' => time() - 30]);

        $limiter->checkOptions(self::IP);

        $this->assertLessThanOrEqual(
            30,
            $this->entries[$key]['lifetime'],
            'Thirty seconds into a sixty second window, the entry has thirty seconds left, not sixty.'
        );
    }

    /**
     * A window that has run out is indistinguishable from one that was never opened. Written as a
     * stale entry rather than by waiting sixty seconds, so the test stays fast and deterministic.
     */
    public function testAWindowThatHasExpiredStartsAgainFromZero(): void
    {
        $limiter = $this->limiter();

        for ($i = 0; $i < 5; $i++) {
            $limiter->checkOptions(self::IP);
        }

        $key = $this->onlyKey();
        $this->entries[$key]['value'] = json_encode(['count' => 5, 'startedAt' => time() - 3600]);

        $limiter->checkOptions(self::IP);

        $this->assertSame(
            1,
            json_decode($this->entries[$key]['value'], true)['count'],
            'A fresh window starts at one, not at six.'
        );
    }

    /**
     * A cache entry that is not the shape this class writes has to read as "no attempts yet"
     * rather than crash the login endpoint. Another module clearing by tag, or an upgrade that
     * changed the format, both look like this.
     */
    public function testTreatsAnUnreadableEntryAsAFreshWindow(): void
    {
        $limiter = $this->limiter();
        $limiter->checkOptions(self::IP);

        $this->entries[$this->onlyKey()]['value'] = 'not json';

        $limiter->checkOptions(self::IP);

        $this->assertSame(1, json_decode($this->entries[$this->onlyKey()]['value'], true)['count']);
    }

    public function testFailuresAreCountedAndThenRefused(): void
    {
        $limiter = $this->limiter();

        for ($i = 0; $i < 3; $i++) {
            $limiter->recordFailure(self::IP);
        }

        $this->expectException(LocalizedException::class);
        $limiter->checkFailures(self::IP);
    }

    /**
     * A successful sign-in has to clear the counter, or three typos followed by a correct passkey
     * still leaves the administrator locked out for the rest of the fifteen minute window.
     */
    public function testASuccessfulSignInClearsTheFailureCount(): void
    {
        $limiter = $this->limiter();

        for ($i = 0; $i < 3; $i++) {
            $limiter->recordFailure(self::IP);
        }
        $limiter->resetFailures(self::IP);

        $limiter->checkFailures(self::IP);

        $this->addToAssertionCount(1);
    }

    /**
     * Two addresses must not share a bucket, or one attacker locks out every administrator on the
     * install. The keys are hashed, so this is asserted on the behaviour rather than the string.
     */
    public function testCountsEachAddressSeparately(): void
    {
        $limiter = $this->limiter();

        for ($i = 0; $i < 5; $i++) {
            $limiter->checkOptions(self::IP);
        }

        $limiter->checkOptions('203.0.113.9');

        $this->addToAssertionCount(1);
    }

    private function onlyKey(): string
    {
        $this->assertCount(1, $this->entries, 'expected exactly one counter to exist');

        return array_key_first($this->entries);
    }

    /**
     * Counters belong to an area. Defaulting to the admin here keeps every pre-existing case in
     * this file measuring exactly what it measured before, when there was only one namespace.
     */
    private function limiter(string $scope = 'admin'): RateLimiter
    {
        return new RateLimiter($this->cache(), $scope);
    }

    private function cache(): FrontendInterface
    {
        $cache = $this->createStub(FrontendInterface::class);

        $cache->method('load')->willReturnCallback(
            fn (string $key) => $this->entries[$key]['value'] ?? false
        );
        $cache->method('save')->willReturnCallback(
            function (string $value, string $key, array $tags = [], $lifetime = null) {
                $this->entries[$key] = ['value' => $value, 'lifetime' => $lifetime];
                return true;
            }
        );
        $cache->method('remove')->willReturnCallback(
            function (string $key) {
                unset($this->entries[$key]);
                return true;
            }
        );

        return $cache;
    }

    /**
     * A success in one area must not clear the other's failure count.
     *
     * This is the defect the scope exists for, and it was live. Every consumer shared one limiter
     * and the key was the address alone, so `resetFailures()` on a successful STOREFRONT passkey
     * sign-in zeroed the counter the ADMIN sign-in was reading. Registering a customer account was
     * therefore enough to make the admin's three-attempt limit unbounded: fail three times against
     * the admin, sign in to your own storefront account, repeat for as long as you like.
     *
     * The oracle is that the admin limiter still refuses AFTER the storefront one has reset. A test
     * that only asserted the two counts differ would pass on an implementation that namespaced the
     * increment and not the reset.
     */
    public function testASuccessInOneAreaDoesNotClearAnothersFailures(): void
    {
        $admin = $this->limiter('admin');
        $customer = $this->limiter('customer');

        for ($i = 0; $i < 3; $i++) {
            $admin->recordFailure(self::IP);
        }

        $customer->resetFailures(self::IP);

        $this->expectException(LocalizedException::class);
        $admin->checkFailures(self::IP);
    }

    /**
     * And the converse, so the scoping is not one-directional: failures in one area must not spend
     * the other's allowance. Without this a shared counter would still lock an administrator out
     * because somebody on the same address was fumbling a storefront code, which is the same bug
     * facing the other way and is how office networks would meet it.
     */
    public function testFailuresInOneAreaDoNotBlockAnother(): void
    {
        $admin = $this->limiter('admin');
        $customer = $this->limiter('customer');

        for ($i = 0; $i < 3; $i++) {
            $customer->recordFailure(self::IP);
        }

        $admin->checkFailures(self::IP);

        $this->addToAssertionCount(1);
    }

    /**
     * The options allowance is keyed the same way, and is the endpoint an unauthenticated caller
     * reaches first. Sharing it would let storefront traffic exhaust the admin's budget.
     */
    public function testTheOptionsAllowanceIsAlsoPerArea(): void
    {
        $admin = $this->limiter('admin');
        $customer = $this->limiter('customer');

        for ($i = 0; $i < 5; $i++) {
            $customer->checkOptions(self::IP);
        }

        $admin->checkOptions(self::IP);

        $this->addToAssertionCount(1);
    }
}
