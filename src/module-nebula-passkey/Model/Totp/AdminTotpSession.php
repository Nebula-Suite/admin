<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Totp;

use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\User\Model\User;

/**
 * Whether this admin session has passed the second factor.
 *
 * The admin counterpart of {@see TotpSession}, and the same shape: the account id is stored
 * alongside the flag rather than a bare boolean, so a session verified for one administrator and
 * then reused for another does not count as verified for the second.
 *
 * WHY `getUser()` IS NARROWED RATHER THAN TRUSTED
 *
 * `Magento\Backend\Model\Auth\Session::getUser()` is documented as returning a non-nullable
 * `Credential\StorageInterface`, and it does not: it answers the user the session holds, which is
 * null before anybody has signed in, and the id every caller wants lives on the concrete `User`.
 * That bad docblock produced twelve baselined PHPStan errors across three packages before it was
 * fixed the same way it is fixed here.
 *
 * Narrowing matters more than it usually would, because of what the null case means. This class is
 * asked "is this session verified" on requests that may have no administrator at all, including the
 * sign-in page itself. Reading an id off null and getting 0 would make "verified for nobody" and
 * "verified for admin 0" the same value, so the answer here is an honest null and `isVerified()`
 * refuses on it.
 */
class AdminTotpSession implements TotpVerificationSessionInterface
{
    /**
     * Distinct from the storefront key on purpose. The two areas have separate sessions, so a
     * collision is not currently possible, and a shared key would make it possible the first time
     * somebody merged them.
     */
    private const KEY = 'nebula_passkey_totp_verified_admin';

    public function __construct(
        private readonly BackendAuthSession $authSession
    ) {
    }

    public function isVerified(): bool
    {
        $adminUserId = $this->currentAdminUserId();
        if ($adminUserId === null) {
            return false;
        }

        $verifiedFor = $this->authSession->getData(self::KEY);

        return $verifiedFor !== null && (int) $verifiedFor === $adminUserId;
    }

    public function markVerified(): void
    {
        $adminUserId = $this->currentAdminUserId();
        if ($adminUserId === null) {
            // Nothing to mark. Writing the flag with no administrator would leave a session that
            // reports verified the moment one signs into it.
            return;
        }

        $this->authSession->setData(self::KEY, $adminUserId);
    }

    public function forget(): void
    {
        $this->authSession->unsetData(self::KEY);
    }

    private function currentAdminUserId(): ?int
    {
        $user = $this->authSession->getUser();

        return $user instanceof User && $user->getId() !== null ? (int) $user->getId() : null;
    }
}
