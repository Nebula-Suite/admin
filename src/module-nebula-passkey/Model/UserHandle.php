<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model;

/**
 * The opaque WebAuthn user handle for a subject.
 *
 * The handle is sent to the authenticator and stored on it, sometimes for years and sometimes on
 * hardware the merchant does not control, so it must not be the primary key. `admin_user_id = 3`
 * would tell anyone who dumped a security key how many administrators an install had and let them
 * address a specific one.
 *
 * Two properties matter and they pull in opposite directions. It has to be STABLE, because a
 * handle that changes orphans every credential already enrolled against it. And it has to be
 * OPAQUE. A hash of the id with a fixed domain prefix is stable by construction and reveals
 * nothing without the id, which the holder of the authenticator does not have.
 *
 * The prefixes are what keeps the two areas apart. Admin 3 and customer 3 are different subjects
 * and must never produce the same handle, because a handle is one of the things an assertion is
 * checked against.
 *
 * Not a secret and not a credential: it identifies, it does not authenticate. Salting it with
 * anything per-install would break every enrolled authenticator the moment the salt was rotated,
 * which is a worse failure than the one it would prevent.
 */
class UserHandle
{
    private const ADMIN_PREFIX = 'admin_user_';
    private const CUSTOMER_PREFIX = 'nebula_passkey_customer_';

    public function forAdmin(int $adminUserId): string
    {
        return hash('sha256', self::ADMIN_PREFIX . $adminUserId);
    }

    public function forCustomer(int $customerId): string
    {
        return hash('sha256', self::CUSTOMER_PREFIX . $customerId);
    }
}
