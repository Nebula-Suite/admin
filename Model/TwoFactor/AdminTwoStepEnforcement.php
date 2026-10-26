<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\TwoFactor;

use Magento\Framework\Module\Manager as ModuleManager;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;

/**
 * Whether THIS module is the one that asks an administrator for a second factor.
 *
 * WHY THIS IS A CLASS AND NOT AN `if` IN THE OBSERVER
 *
 * It answers the question that decides whether a whole enforcement path runs, and getting it wrong
 * in either direction is bad in a different way. Enforcing when `Magento_TwoFactorAuth` is also
 * enforcing gives an administrator two challenges from two modules, neither of which knows about
 * the other, and the likeliest outcome is a redirect loop between them. Enforcing when nothing else
 * does, but where the administrator has no secret, locks somebody out of an admin nobody can let
 * them back into.
 *
 * So the rule is stated once, in one place, and tested on its own.
 *
 * THE RULE
 *
 * Nebula enforces only when both are true:
 *
 *   1. `Magento_TwoFactorAuth` is NOT enabled. When it is, it owns the second factor and this
 *      module's job is the bridge next door, which lets a user-verified passkey satisfy it. Two
 *      enforcers on one sign-in route is the combination nobody tests and everybody hits.
 *   2. The administrator has a CONFIRMED secret. Not an enrolment in progress, which is somebody
 *      who scanned a QR code and closed the tab, and treating that as active would lock them out
 *      of their own account with no way back in.
 *
 * The order matters for cost rather than correctness: the module check is a config read and the
 * secret check is a query, so the cheap one that is false on most installs goes first.
 */
class AdminTwoStepEnforcement
{
    private const TFA_MODULE = 'Magento_TwoFactorAuth';

    public function __construct(
        private readonly ModuleManager $moduleManager,
        private readonly TotpSecretStorage $secretStorage
    ) {
    }

    /**
     * Whether this administrator must pass Nebula's second factor before going anywhere.
     */
    public function isRequiredFor(int $adminUserId): bool
    {
        if (!$this->isTheEnforcer()) {
            return false;
        }

        return $this->secretStorage->isConfirmed($adminUserId);
    }

    /**
     * Whether this module is the one enforcing at all on this install.
     *
     * Exposed separately because the admin's own two-step PAGE needs the same answer: offering to
     * turn on a factor that a different module is going to ask for, in a different way, on a
     * different screen, is an offer worth not making.
     */
    public function isTheEnforcer(): bool
    {
        return !$this->moduleManager->isEnabled(self::TFA_MODULE);
    }
}
