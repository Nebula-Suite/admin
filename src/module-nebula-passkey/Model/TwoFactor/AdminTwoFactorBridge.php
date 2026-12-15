<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\TwoFactor;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Whether a passkey sign-in satisfies the install's two-factor requirement.
 *
 * WHY THIS EXISTS AT ALL
 *
 * `Magento_TwoFactorAuth` enforces itself with an observer on `controller_action_predispatch` that
 * redirects every admin request until the session has been granted. That means passkey sign-in
 * already fails CLOSED: without this class an administrator who signs in with an authenticator is
 * still sent to the 2FA screen, which is safe but is also the behaviour that makes people turn
 * passkeys off and go back to passwords.
 *
 * THE ARGUMENT FOR GRANTING
 *
 * A passkey asserted WITH USER VERIFICATION is possession of the authenticator plus a biometric, a
 * PIN or a screen unlock. That is two factors by every definition of the term, and it is the basis
 * on which NIST, FIDO and every major platform treat a user-verified passkey as multi-factor.
 * Requiring a TOTP code on top is not a third factor in any meaningful sense; it is the same
 * knowledge factor a second time, entered from the same device.
 *
 * THE ARGUMENT FOR THE CONDITIONS
 *
 * Only when user verification ACTUALLY happened, read off the signed authenticator data rather than
 * inferred from what the options asked for. Options are generated with `userVerification: preferred`
 * so that older authenticators can still enrol, and "preferred" is a request an authenticator is
 * free to decline. An assertion that only proved presence is one factor and gets nothing here.
 *
 * And only when the merchant leaves it on. Some installs are under a compliance regime that names
 * specific second factors, and this is not the module's decision to make on their behalf.
 *
 * WHY IT REACHES THROUGH THE OBJECT MANAGER
 *
 * `Magento_TwoFactorAuth` is optional and, on the install this was written against, disabled. Its
 * classes are on disk and autoloadable either way, but its DI preferences are not registered when
 * it is off, so type-hinting `TfaSessionInterface` in a constructor makes THIS module fail to
 * instantiate on every install that does not run it. There is no declarative way to say "inject
 * this only if that module is enabled", and the alternative, a hard dependency, would be a passkey
 * module that cannot be installed without two-factor auth.
 *
 * So: the module manager decides, and the lookup happens once the answer is yes. That is the same
 * shape Magento's own optional-module integrations use, and it is confined to this one class.
 */
class AdminTwoFactorBridge
{
    public const XML_PATH_SATISFIES_2FA = 'nebula_passkey/general/passkey_satisfies_2fa';

    private const TFA_MODULE = 'Magento_TwoFactorAuth';
    private const TFA_SESSION = \Magento\TwoFactorAuth\Api\TfaSessionInterface::class;

    public function __construct(
        private readonly ModuleManager $moduleManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ObjectManagerInterface $objectManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Called after a passkey was registered in an already authenticated session: that session just
     * proved possession of the authenticator, so Magento's gate must not challenge it again. Does
     * nothing when `Magento_TwoFactorAuth` is off, and never throws.
     */
    public function grantAfterRegistration(): void
    {
        if (!$this->moduleManager->isEnabled(self::TFA_MODULE)) {
            return;
        }

        try {
            $this->objectManager->get(self::TFA_SESSION)->grantAccess();
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Nebula Passkey: could not grant the two-factor session after registration: ' . $e->getMessage()
            );
        }
    }

    /**
     * Called immediately after a passkey sign-in has seated the admin session.
     *
     * Returns whether the two-factor requirement was satisfied by this sign-in, which the caller
     * uses only to decide where to send the browser. A false answer is not a failure: it means the
     * administrator goes on to the ordinary 2FA screen.
     */
    public function grantIfPasskeyCountsAsTwoFactors(bool $userVerified): bool
    {
        if (!$userVerified) {
            return false;
        }

        if (!$this->moduleManager->isEnabled(self::TFA_MODULE)) {
            // Nothing to satisfy. Reporting false here is honest: no second factor was waived,
            // because the install does not ask for one.
            return false;
        }

        if (!$this->scopeConfig->isSetFlag(self::XML_PATH_SATISFIES_2FA)) {
            return false;
        }

        try {
            $tfaSession = $this->objectManager->get(self::TFA_SESSION);
            $tfaSession->grantAccess();

            return true;
        } catch (\Throwable $e) {
            // Failing to grant leaves the administrator at the 2FA screen, which is the safe
            // direction, so this is logged rather than thrown: a broken bridge must not turn a
            // valid passkey sign-in into an error page.
            $this->logger->warning(
                'Nebula Passkey: could not grant the two-factor session after a passkey sign-in: '
                . $e->getMessage()
            );

            return false;
        }
    }
}
