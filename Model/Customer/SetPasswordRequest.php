<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

/**
 * One administrator setting one customer's password.
 *
 * A value object rather than seven arguments, and the reason it carries the
 * administrator's identity is that {@see PasswordSetter} dispatches the audit
 * event: who did it is part of the record, not a detail of the caller.
 *
 * The password lives here and nowhere else. It is never logged, never put in a
 * response, and never written to the event payload.
 */
class SetPasswordRequest
{
    /**
     * @param int $customerId
     * @param string $newPassword
     * @param bool $notifyCustomer
     * @param bool $unlockAccount
     * @param int $adminUserId
     * @param string $adminUsername
     * @param string $remoteIp
     */
    public function __construct(
        public readonly int $customerId,
        public readonly string $newPassword,
        public readonly bool $notifyCustomer,
        public readonly bool $unlockAccount,
        public readonly int $adminUserId,
        public readonly string $adminUsername,
        public readonly string $remoteIp
    ) {
    }
}
