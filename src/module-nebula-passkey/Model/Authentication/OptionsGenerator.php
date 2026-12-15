<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Authentication;

use Nebula\Passkey\Api\V1\AdminAuthenticationOptionsInterface;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Model\Ceremony\AuthenticationCeremony;
use Nebula\Passkey\Model\Config\AdminRelyingParty;

/**
 * Start an assertion ceremony for the admin login page.
 *
 * The ceremony is `Model\Ceremony\AuthenticationCeremony`, shared with the storefront. What is
 * admin-specific is the relying party, the credential store consulted for `allowCredentials`, and
 * the throttle: this is one of only two endpoints in the module reachable without a session.
 */
class OptionsGenerator implements AdminAuthenticationOptionsInterface
{
    public function __construct(
        private readonly AdminCredentialRepositoryInterface $credentialRepository,
        private readonly RateLimiter $rateLimiter,
        private readonly AdminUserLoader $adminUserLoader,
        private readonly AuthenticationCeremony $ceremony,
        private readonly AdminRelyingParty $relyingParty,
        private readonly ClientIpResolver $clientIpResolver
    ) {
    }

    public function generate(?string $username = null): string
    {
        $this->rateLimiter->checkOptions($this->clientIpResolver->resolve());

        return $this->ceremony->createOptions($this->relyingParty, $this->allowedCredentials($username));
    }

    /**
     * The credentials this username may assert with, or none.
     *
     * An unknown username yields an empty list, which is also what a known username with no
     * passkeys yields, so the two are indistinguishable from outside. That is the only enumeration
     * defence available here without lying about which credentials exist, and it is the reason an
     * unknown user is not an error.
     *
     * @return string[] Base64 credential IDs.
     */
    private function allowedCredentials(?string $username): array
    {
        if ($username === null || $username === '') {
            return [];
        }

        $adminUser = $this->adminUserLoader->loadByUsername($username);
        if ($adminUser === null) {
            return [];
        }

        return array_map(
            static fn ($credential) => $credential->getCredentialId(),
            array_values($this->credentialRepository->getByAdminUserId((int) $adminUser->getId()))
        );
    }
}
