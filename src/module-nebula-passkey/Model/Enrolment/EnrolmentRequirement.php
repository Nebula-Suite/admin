<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Enrolment;

use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;

/**
 * Whether a signed-in customer must enrol a second factor, and whether they may still postpone it.
 *
 * Either factor counts: a passkey or a confirmed TOTP secret. A customer who signed in with a
 * passkey has one, so that sign-in satisfies the rule for the same reason `passkey_satisfies_2fa`
 * waives the code. An unconfirmed TOTP enrolment does not count; it protects nothing.
 */
class EnrolmentRequirement
{
    private const DAY = 86400;

    /**
     * @param \Nebula\Passkey\Model\Enrolment\EnrolmentConfig $config
     * @param \Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface $credentials
     * @param \Nebula\Passkey\Model\Totp\TotpSecretStorage $secretStorage
     * @param \Nebula\Passkey\Model\Enrolment\GraceClock $graceClock
     */
    public function __construct(
        private readonly EnrolmentConfig $config,
        private readonly CustomerCredentialRepositoryInterface $credentials,
        private readonly TotpSecretStorage $secretStorage,
        private readonly GraceClock $graceClock
    ) {
    }

    /**
     * Evaluate the rule for one customer on one website.
     *
     * Cheap checks first: the setting is a config read and is off on most installs, the factor
     * checks are queries.
     *
     * @param int $customerId
     * @param int $groupId
     * @param int $websiteId
     * @param int $now Unix timestamp
     * @return \Nebula\Passkey\Model\Enrolment\EnrolmentStatus
     */
    public function evaluate(int $customerId, int $groupId, int $websiteId, int $now): EnrolmentStatus
    {
        if (
            $customerId <= 0
            || !$this->config->isEnforced($websiteId)
            || in_array($groupId, $this->config->getExemptGroupIds($websiteId), true)
            || $this->hasFactor($customerId)
        ) {
            return new EnrolmentStatus(false);
        }

        $graceDays = $this->config->getGraceDays($websiteId);
        if ($graceDays === 0) {
            return new EnrolmentStatus(true);
        }

        $graceEndsAt = $this->graceClock->startedAt($customerId, $now) + $graceDays * self::DAY;

        return new EnrolmentStatus(true, $graceEndsAt > $now ? $graceEndsAt : 0);
    }

    /**
     * @param int $customerId
     * @return bool
     */
    private function hasFactor(int $customerId): bool
    {
        return $this->credentials->countByCustomerId($customerId) > 0
            || $this->secretStorage->isConfirmed($customerId);
    }
}
