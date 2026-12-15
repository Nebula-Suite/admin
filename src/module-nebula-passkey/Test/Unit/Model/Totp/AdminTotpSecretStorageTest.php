<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Totp;

/**
 * The same storage, bound to the admin table, proved by the same assertions.
 *
 * WHY A SUBCLASS RATHER THAN A SECOND TEST FILE
 *
 * There is one implementation of TOTP secret storage and two bindings of it, so what has to be
 * proved about the admin is not "something similar" but *exactly* what is already proved about the
 * customer: that the secret round-trips through encryption, that an unconfirmed enrolment is never
 * in force, that restarting an enrolment clears the old confirmation and time step, and above all
 * that a time step cannot be claimed twice. Inheriting the cases states that identity instead of
 * describing it, and PHPUnit re-runs every one of them here.
 *
 * A copied file would let the two drift, and the replay guard is the thing that must not drift. A
 * data provider over the two bindings was the other option and is worse: every case would then
 * carry two parameters it does not use, and a case that forgot to thread them through would quietly
 * test the customer binding twice.
 *
 * WHAT THIS ACTUALLY CATCHES
 *
 * The fakes in the parent honour the subject predicate rather than ignoring it, so an implementation
 * that addressed `customer_id` while claiming to serve the admin matches no row here and every
 * inherited case fails. That is the whole point: without a fake that honours the predicate, both
 * bindings would pass whatever column the code used.
 */
class AdminTotpSecretStorageTest extends TotpSecretStorageTest
{
    protected function table(): string
    {
        return 'admin_totp_secret';
    }

    protected function subjectColumn(): string
    {
        return 'admin_user_id';
    }
}
