<?php

declare(strict_types=1);

namespace Nebula\Passkey\ViewModel;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;
use Nebula\Passkey\Model\Totp\RecoveryCodes;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;

/**
 * What the admin can see, and do, about somebody's sign-in security.
 *
 * WHY THE ANSWER DIFFERS DEPENDING ON WHOSE RECORD IT IS
 *
 * Nobody can enrol an authenticator for somebody else. A WebAuthn ceremony is bound to the browser
 * performing it, and a TOTP QR code has to be scanned by the person holding the phone. So a "set up
 * a passkey" button on another administrator's record would be promising something the
 * specification does not allow, and on your own record it is simply a link to the page that already
 * does it.
 *
 * That leaves two genuinely different screens sharing one section:
 *
 *   * YOUR OWN record: what you have, and a link to manage it.
 *   * SOMEBODY ELSE'S: what they have, and the ability to take it away.
 *
 * Revocation is gated on its own ACL resource rather than on whoever can edit users, because
 * stripping every administrator's passkey puts the install back on passwords. See
 * Model\Recovery\CredentialRevoker.
 */
class SecurityStatus implements ArgumentInterface
{
    public function __construct(
        private readonly AdminCredentialRepositoryInterface $adminCredentials,
        private readonly CustomerCredentialRepositoryInterface $customerCredentials,
        private readonly TotpSecretStorage $secretStorage,
        private readonly RecoveryCodes $recoveryCodes,
        private readonly AuthorizationInterface $authorization,
        private readonly UserContextInterface $userContext,
        private readonly UrlInterface $url,
        private readonly FormKey $formKey
    ) {
    }

    public function countAdminPasskeys(int $adminUserId): int
    {
        return $adminUserId === 0 ? 0 : $this->adminCredentials->countByAdminUserId($adminUserId);
    }

    public function countCustomerPasskeys(int $customerId): int
    {
        return $customerId === 0 ? 0 : $this->customerCredentials->countByCustomerId($customerId);
    }

    public function customerHasTwoStep(int $customerId): bool
    {
        return $customerId !== 0 && $this->secretStorage->isConfirmed($customerId);
    }

    public function countCustomerRecoveryCodes(int $customerId): int
    {
        return $customerId === 0 ? 0 : $this->recoveryCodes->countRemaining($customerId);
    }

    /**
     * Whether the record on screen belongs to the person looking at it.
     *
     * A new user has no id yet, which is neither yours nor somebody else's; treating it as "not
     * yours" is what stops an unsaved form offering to revoke nothing.
     */
    public function isOwnAdminRecord(int $adminUserId): bool
    {
        return $adminUserId !== 0 && $adminUserId === (int) $this->userContext->getUserId();
    }

    public function mayRevoke(): bool
    {
        return $this->authorization->isAllowed('Nebula_Passkey::revoke_others');
    }

    public function getFormKey(): string
    {
        return $this->formKey->getFormKey();
    }

    public function getOwnPasskeysUrl(): string
    {
        return $this->url->getUrl('nebulapasskey/passkey/index');
    }

    public function getRevokeAdminPasskeysUrl(int $adminUserId): string
    {
        return $this->url->getUrl('nebulapasskey/revoke/adminPasskeys', ['user_id' => $adminUserId]);
    }

    public function getRevokeCustomerPasskeysUrl(int $customerId): string
    {
        return $this->url->getUrl('nebulapasskey/revoke/customerPasskeys', ['customer_id' => $customerId]);
    }

    public function getResetCustomerTwoStepUrl(int $customerId): string
    {
        return $this->url->getUrl('nebulapasskey/revoke/customerTwoStep', ['customer_id' => $customerId]);
    }
}
