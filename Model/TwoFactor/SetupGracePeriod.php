<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\TwoFactor;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * How long a new administrator may use the admin before a second factor is set up.
 *
 * Counted from the account's creation rather than from its first sign-in, so an account that sat
 * unused does not hold a fresh window open for whoever signs in with it first. Computed from
 * `admin_user.created` and one setting, so there is no clock of its own to store or reset.
 */
class SetupGracePeriod
{
    public const XML_PATH_HOURS = 'nebula_passkey/general/admin_setup_grace_hours';

    private const HOUR = 3600;

    /**
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * The configured length in hours; anything that is not a positive whole number reads as 0.
     *
     * @return int
     */
    public function getHours(): int
    {
        return max(0, (int) $this->scopeConfig->getValue(self::XML_PATH_HOURS));
    }

    /**
     * When the window closes for an account created at `$created`, or 0 when there is none.
     *
     * @param string|null $created `admin_user.created`, which Magento reads and writes in UTC
     * @return int Unix timestamp
     */
    public function endsAt(?string $created): int
    {
        $hours = $this->getHours();
        if ($hours === 0 || $created === null || $created === '') {
            return 0;
        }

        try {
            $createdAt = new \DateTimeImmutable($created, new \DateTimeZone('UTC'));
        } catch (\Exception $e) {
            return 0;
        }

        return $createdAt->getTimestamp() + $hours * self::HOUR;
    }

    /**
     * Seconds left in the window at `$now`; 0 once it has closed.
     *
     * @param string|null $created
     * @param int $now Unix timestamp
     * @return int
     */
    public function secondsLeft(?string $created, int $now): int
    {
        return max(0, $this->endsAt($created) - $now);
    }
}
