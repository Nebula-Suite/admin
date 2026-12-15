<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Totp;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Whether a customer's passkey sign-in also answers their second factor.
 *
 * The same argument as the admin side, and the same conditions, but a separate decision and a
 * separate setting, for the same reason the relying parties are separate: a merchant who wants
 * administrators held to a stricter rule than shoppers should be able to say so, and a single flag
 * would make that impossible.
 *
 * A passkey asserted WITH user verification is possession of the authenticator plus a biometric, a
 * PIN or a screen unlock. That is two factors, and asking a customer for a TOTP code on top is the
 * thing that makes people turn both off. An assertion that only proved presence is one factor and
 * gets nothing.
 *
 * There is no module-availability check here, unlike the admin bridge: the second factor being
 * satisfied is this module's own, so it is always present.
 *
 * ONE CLASS, TWO SUBJECTS, like the storage it reads. The config path and the scope it is read in
 * are injected, because those are the only things that differ: the storefront flag is per store
 * view, and the admin's is a single value for the whole install, since there is one admin. The
 * conditions, and the rule that an assertion which only proved PRESENCE gets nothing, are
 * properties of what a passkey is rather than of who is holding one.
 */
class PasskeySatisfiesTotp
{
    public const XML_PATH_SATISFIES_2FA = 'nebula_passkey/frontend/passkey_satisfies_2fa';

    /**
     * @param string $configPath the flag governing this subject
     * @param string $configScope the scope to read it in. The storefront's is per store view; the
     *                            admin's is install-wide, because there is one admin.
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly TotpSecretStorage $secretStorage,
        private readonly TotpVerificationSessionInterface $totpSession,
        private readonly string $configPath,
        private readonly string $configScope
    ) {
    }

    /**
     * Called immediately after a passkey sign-in has seated the session.
     *
     * @return bool Whether the second factor was satisfied by this sign-in. False is not a failure:
     *              it means the account goes on to the ordinary challenge.
     */
    public function grantIfPasskeyCountsAsTwoFactors(int $subjectId, bool $userVerified): bool
    {
        if (!$userVerified) {
            return false;
        }

        if (!$this->secretStorage->isConfirmed($subjectId)) {
            // No second factor to satisfy. Reporting false is the honest answer: nothing was
            // waived, because nothing was being asked for.
            return false;
        }

        if (!$this->scopeConfig->isSetFlag($this->configPath, $this->configScope)) {
            return false;
        }

        $this->totpSession->markVerified();

        return true;
    }
}
