<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Registration;

use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Api\V1\AdminRegistrationOptionsInterface;
use Nebula\Passkey\Model\Authentication\AdminUserLoader;
use Nebula\Passkey\Model\Ceremony\RegistrationCeremony;
use Nebula\Passkey\Model\Ceremony\RegistrationRequest;
use Nebula\Passkey\Model\Config\AdminRelyingParty;
use Nebula\Passkey\Model\UserHandle;

/**
 * Start a registration ceremony for an administrator.
 *
 * Everything specification-shaped moved to `Model\Ceremony\RegistrationCeremony` on 2026-08-06 so
 * the storefront could run the identical ceremony. What is left here is what makes this the ADMIN
 * one: which relying party, which credential store, and which directory the subject comes from.
 */
class OptionsGenerator implements AdminRegistrationOptionsInterface
{
    public function __construct(
        private readonly AdminCredentialRepositoryInterface $credentialRepository,
        private readonly AdminUserLoader $adminUserLoader,
        private readonly RegistrationCeremony $ceremony,
        private readonly AdminRelyingParty $relyingParty,
        private readonly UserHandle $userHandle
    ) {
    }

    public function generate(int $adminUserId): string
    {
        $adminUser = $this->adminUserLoader->loadById($adminUserId);
        if ($adminUser === null) {
            throw new NoSuchEntityException(__('Admin user not found.'));
        }

        $displayName = trim((string) $adminUser->getFirstname() . ' ' . (string) $adminUser->getLastname())
            ?: (string) $adminUser->getUsername();

        $existing = array_map(
            static fn ($credential) => $credential->getCredentialId(),
            array_values($this->credentialRepository->getByAdminUserId($adminUserId))
        );

        return $this->ceremony->createOptions(
            $this->relyingParty,
            new RegistrationRequest(
                subjectId: $adminUserId,
                username: (string) $adminUser->getUsername(),
                displayName: $displayName,
                userHandle: $this->userHandle->forAdmin($adminUserId),
                excludeCredentialIds: $existing
            )
        );
    }
}
