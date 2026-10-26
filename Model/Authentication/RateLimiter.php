<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Authentication;

use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Per-address throttling for the two unauthenticated passkey endpoints.
 *
 * Counters live in this module's own cache type (`nebula_passkey_throttle`), not in the config
 * cache they used to live in. See `Model\Cache\Type\PasskeyThrottle` for why that mattered.
 *
 * COUNTERS ARE NAMESPACED PER AREA, and that is a security property rather than tidiness.
 *
 * The key used to be the address alone, and every consumer shared one instance, so the admin
 * sign-in and the storefront sign-in incremented and cleared the SAME counter. `resetFailures()` is
 * called on every successful assertion, so a successful storefront passkey sign-in cleared the
 * admin's failure count for that address. Anyone able to register a customer account could
 * therefore defeat the admin throttle indefinitely: knock three times against the admin, sign in to
 * their own storefront account to zero the counter, repeat. The limit read as three attempts and
 * was in practice unbounded.
 *
 * There is no default scope. Every binding in `di.xml` names one, so a new consumer that forgets to
 * fails to construct instead of silently sharing somebody else's counter.
 *
 * Windows are fixed, not sliding. The previous version wrote the incremented count back with a
 * full fresh TTL, so a caller who kept knocking just inside the window pushed its expiry ahead of
 * itself and stayed blocked indefinitely, while a caller who stopped for one TTL got a clean slate
 * either way. Storing when the window opened, alongside the count, makes "five in sixty seconds"
 * mean what it says.
 */
class RateLimiter
{
    private const OPTIONS_LIMIT = 5;
    private const OPTIONS_WINDOW = 60;
    private const FAILURE_LIMIT = 3;
    private const FAILURE_WINDOW = 900;

    private const CACHE_TAG = 'nebula_passkey';

    /**
     * @param string $scope the area these counters belong to, `admin` or `customer`. Part of the
     *                      cache key, so two areas cannot read, increment or clear each other's.
     */
    public function __construct(
        private readonly FrontendInterface $cache,
        private readonly string $scope
    ) {
    }

    /**
     * @throws LocalizedException When the options rate limit is exceeded
     */
    public function checkOptions(string $ip): void
    {
        $key = $this->key('options', $ip);
        [$count, $startedAt] = $this->read($key, self::OPTIONS_WINDOW);

        if ($count >= self::OPTIONS_LIMIT) {
            throw new LocalizedException(__('Too many passkey requests. Please try again later.'));
        }

        $this->write($key, $count + 1, $startedAt, self::OPTIONS_WINDOW);
    }

    public function recordFailure(string $ip): void
    {
        $key = $this->key('failures', $ip);
        [$count, $startedAt] = $this->read($key, self::FAILURE_WINDOW);

        if ($count >= self::FAILURE_LIMIT) {
            return;
        }

        $this->write($key, $count + 1, $startedAt, self::FAILURE_WINDOW);
    }

    /**
     * @throws LocalizedException When too many failures have been recorded
     */
    public function checkFailures(string $ip): void
    {
        [$count] = $this->read($this->key('failures', $ip), self::FAILURE_WINDOW);

        if ($count >= self::FAILURE_LIMIT) {
            throw new LocalizedException(__('Too many failed passkey attempts. Please try again later.'));
        }
    }

    public function resetFailures(string $ip): void
    {
        $this->cache->remove($this->key('failures', $ip));
    }

    /**
     * @return array{0: int, 1: int} The count so far and the timestamp the window opened. A window
     *                               that has run out reads as zero starting now, so an expired
     *                               entry and a missing one behave identically.
     */
    private function read(string $key, int $window): array
    {
        $now = time();
        $raw = $this->cache->load($key);

        if (!is_string($raw) || $raw === '') {
            return [0, $now];
        }

        $decoded = json_decode($raw, true);

        if (!is_array($decoded) || !isset($decoded['count'], $decoded['startedAt'])) {
            return [0, $now];
        }

        $startedAt = (int) $decoded['startedAt'];

        if ($startedAt + $window <= $now) {
            return [0, $now];
        }

        return [(int) $decoded['count'], $startedAt];
    }

    /**
     * The entry expires when the window does, never later, so the cache TTL and the window agree.
     */
    private function write(string $key, int $count, int $startedAt, int $window): void
    {
        $remaining = max(1, $startedAt + $window - time());

        $this->cache->save(
            json_encode(['count' => $count, 'startedAt' => $startedAt], JSON_THROW_ON_ERROR),
            $key,
            [self::CACHE_TAG],
            $remaining
        );
    }

    private function key(string $type, string $ip): string
    {
        return sprintf('nebula_passkey_%s_%s_%s', $this->scope, $type, hash('sha256', $ip));
    }
}
