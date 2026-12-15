<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

use Magento\Customer\Model\AuthenticationInterface;

/**
 * Clears a customer's failed-sign-in lock, and nothing else.
 *
 * The write already existed inside the set-password act (`PasswordSetter` calls
 * `AuthenticationInterface::unlock()` when the unlock box is ticked). This is the
 * same call with no password change around it, so an administrator can clear a
 * lock without touching anybody's credentials — the case core has no control for
 * and the set-password dialog could only reach as a side effect.
 *
 * `unlock()` zeroes `failures_num` and nulls `lock_expires`. It is idempotent: on
 * an account that is not locked it is a harmless no-op, so a stale row that is
 * clicked after the lock has already lapsed does no damage.
 */
class AccountUnlocker
{
    /**
     * @param \Magento\Customer\Model\AuthenticationInterface $authentication
     */
    public function __construct(
        private readonly AuthenticationInterface $authentication
    ) {
    }

    /**
     * @param int $customerId
     * @return void
     */
    public function unlock(int $customerId): void
    {
        $this->authentication->unlock($customerId);
    }
}
