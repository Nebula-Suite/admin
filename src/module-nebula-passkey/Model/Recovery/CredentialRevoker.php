<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Recovery;

use Magento\Framework\Event\ManagerInterface as EventManager;
use Psr\Log\LoggerInterface;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;
use Nebula\Passkey\Model\TwoFactor\AdminPasskeyFactor;
use Nebula\Passkey\Model\Totp\RecoveryCodes;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;

/**
 * Taking somebody's authenticators away, on their behalf.
 *
 * WHY THIS EXISTS, WHICH IS NOT THE OBVIOUS REASON
 *
 * The obvious reason is offboarding, and it is the weaker one: deleting an admin user or a customer
 * already cascades their credentials away.
 *
 * The real reason is that without it, turning on a second factor is a ONE-WAY DOOR. A customer who
 * loses their phone and their recovery codes has no path back into their account, and neither does
 * the merchant: the storefront has no help desk that can verify identity out of band, and every
 * other route in is gated by the very factor they cannot produce. The same is true of an
 * administrator whose authenticator is gone. Somebody has to be able to say "clear it, they will
 * enrol again", and that somebody is another administrator.
 *
 * WHY IT IS LOUD
 *
 * Every call is logged and dispatches an event. Revoking is the only operation in this module that
 * REDUCES the security of an account somebody else owns, and at scale it is a downgrade attack:
 * strip every administrator's passkey and the install is back to passwords, which is what an
 * attacker holding one stolen session would want next. The ACL keeps most people out; the log is
 * what makes it visible when the ACL was not enough.
 *
 * WHAT IT DELIBERATELY DOES NOT DO
 *
 * It does not enrol anything. A WebAuthn ceremony is bound to the browser performing it, so no
 * administrator can register a passkey on another person's behalf; the same is true of scanning a
 * TOTP QR code. Revocation is the whole of what one account can do for another, and a form offering
 * "set up" for somebody else would be promising something the specification does not allow.
 */
class CredentialRevoker
{
    public function __construct(
        private readonly AdminCredentialRepositoryInterface $adminCredentials,
        private readonly CustomerCredentialRepositoryInterface $customerCredentials,
        private readonly TotpSecretStorage $secretStorage,
        private readonly RecoveryCodes $recoveryCodes,
        private readonly EventManager $eventManager,
        private readonly LoggerInterface $logger,
        private readonly AdminPasskeyFactor $passkeyFactor
    ) {
    }

    /**
     * Remove every passkey belonging to an administrator.
     *
     * @param int $actingAdminUserId Who asked, so the log says something useful.
     * @return int How many were removed.
     */
    public function revokeAdminPasskeys(int $adminUserId, int $actingAdminUserId): int
    {
        $credentials = $this->adminCredentials->getByAdminUserId($adminUserId);

        foreach ($credentials as $credential) {
            $this->adminCredentials->delete($credential);
        }

        $this->passkeyFactor->removed($adminUserId);
        $this->announce('admin', $adminUserId, $actingAdminUserId, count($credentials), false);

        return count($credentials);
    }

    /**
     * Remove every passkey belonging to a customer.
     *
     * @return int How many were removed.
     */
    public function revokeCustomerPasskeys(int $customerId, int $actingAdminUserId): int
    {
        $credentials = $this->customerCredentials->getByCustomerId($customerId);

        foreach ($credentials as $credential) {
            $this->customerCredentials->delete($credential);
        }

        $this->announce('customer', $customerId, $actingAdminUserId, count($credentials), false);

        return count($credentials);
    }

    /**
     * Clear a customer's two-step verification, secret and recovery codes alike.
     *
     * Both, always. Leaving the recovery codes behind would leave a set of permanent, non-expiring
     * keys to an account whose owner has been told their second factor is gone, and they would work
     * again the moment somebody enrolled a new secret.
     */
    public function resetCustomerTwoStep(int $customerId, int $actingAdminUserId): void
    {
        $this->secretStorage->remove($customerId);
        $this->recoveryCodes->removeAll($customerId);

        $this->announce('customer', $customerId, $actingAdminUserId, 0, true);
    }

    private function announce(
        string $subjectType,
        int $subjectId,
        int $actingAdminUserId,
        int $passkeysRemoved,
        bool $twoStepReset
    ): void {
        $this->logger->warning(sprintf(
            'Nebula Passkey: admin user %d revoked credentials for %s %d '
            . '(%d passkey(s) removed, two-step reset: %s).',
            $actingAdminUserId,
            $subjectType,
            $subjectId,
            $passkeysRemoved,
            $twoStepReset ? 'yes' : 'no'
        ));

        // An event as well as a log, so an install that keeps an audit trail can record this
        // without patching the module.
        $this->eventManager->dispatch('nebula_passkey_credentials_revoked', [
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'acting_admin_user_id' => $actingAdminUserId,
            'passkeys_removed' => $passkeysRemoved,
            'two_step_reset' => $twoStepReset,
        ]);
    }
}
