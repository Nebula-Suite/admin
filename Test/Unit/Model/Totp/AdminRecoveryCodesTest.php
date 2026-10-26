<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Totp;

/**
 * The same recovery codes, bound to the admin table, proved by the same assertions.
 *
 * The reasoning is recorded on {@see AdminTotpSecretStorageTest} and applies here with one thing
 * added: for an administrator these codes matter more than they do for a customer. A customer who
 * loses their phone can be reset by a merchant from the admin. Nobody above an administrator can
 * reset theirs from a screen, so a recovery code that failed to be single use, or that could be
 * spent against the wrong account, is the difference between a way back in and a way in for
 * somebody else.
 *
 * The parent's fake refuses any predicate it does not recognise, so a binding that addressed the
 * customer column here would not silently match nothing: it would throw naming the condition it did
 * not understand.
 */
class AdminRecoveryCodesTest extends RecoveryCodesTest
{
    protected function table(): string
    {
        return 'admin_totp_recovery_code';
    }

    protected function subjectColumn(): string
    {
        return 'admin_user_id';
    }
}
