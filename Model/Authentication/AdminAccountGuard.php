<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Authentication;

use Magento\Framework\Exception\AuthenticationException;
use Magento\User\Model\User;

/**
 * The account-state checks Magento applies to a password login, applied to a passkey login too.
 *
 * A password login reaches `Magento\User\Model\User::verifyIdentity()`, which does three things in
 * order: validate the hash, refuse a disabled account, and refuse an account with no role. Passkey
 * login replaces the first of those with a WebAuthn assertion, and until 2026-08-06 it dropped the
 * other two on the floor: `Verify` called `setUser()` and `processLogin()` straight after the
 * assertion checked out.
 *
 * The consequence was that **deactivating an administrator did not revoke their passkey**. Clearing
 * `is_active`, or removing the user's role, is what an operator does when someone leaves or an
 * account is suspected compromised; on an install with this module both were a no-op for anyone
 * holding a registered authenticator. Nothing reported it, because from Magento's side a valid
 * session had simply appeared.
 *
 * The messages are deliberately the same strings Magento uses, so a disabled user gets one answer
 * whichever way they try to sign in and the difference is not an oracle.
 */
class AdminAccountGuard
{
    /**
     * @throws AuthenticationException When this account may not be signed in to.
     */
    public function assertMayAuthenticate(User $user): void
    {
        if (!$user->getId()) {
            throw new AuthenticationException(
                __(
                    'The account sign-in was incorrect or your account is disabled temporarily. '
                    . 'Please wait and try again later.'
                )
            );
        }

        if ((string) $user->getIsActive() !== '1') {
            throw new AuthenticationException(
                __(
                    'The account sign-in was incorrect or your account is disabled temporarily. '
                    . 'Please wait and try again later.'
                )
            );
        }

        if (!$user->hasAssigned2Role($user->getId())) {
            throw new AuthenticationException(__('More permissions are needed to access this.'));
        }
    }
}
