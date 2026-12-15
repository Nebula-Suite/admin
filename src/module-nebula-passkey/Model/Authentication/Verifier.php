<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Authentication;

use Magento\Framework\Exception\AuthenticationException;
use Nebula\Passkey\Api\V1\AdminAuthenticationVerifierInterface;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Api\V1\Data\AdminAuthResultInterface;
use Nebula\Passkey\Model\Ceremony\AuthenticationCeremony;
use Nebula\Passkey\Model\Config\AdminRelyingParty;
use Nebula\Passkey\Model\WebAuthn\Serializer as WebauthnSerializer;
use Psr\Log\LoggerInterface;

/**
 * Finish an assertion ceremony and say which administrator it was.
 *
 * The ceremony is `Model\Ceremony\AuthenticationCeremony`, shared with the storefront. This class
 * owns the three things that are not the specification: which store the credential comes from,
 * whether the account behind it may still sign in, and the failure counter.
 */
class Verifier implements AdminAuthenticationVerifierInterface
{
    public function __construct(
        private readonly AdminCredentialRepositoryInterface $credentialRepository,
        private readonly RateLimiter $rateLimiter,
        private readonly AdminUserLoader $adminUserLoader,
        private readonly AuthenticationCeremony $ceremony,
        private readonly WebauthnSerializer $webauthnSerializer,
        private readonly AdminRelyingParty $relyingParty,
        private readonly ClientIpResolver $clientIpResolver,
        private readonly AdminAccountGuard $accountGuard,
        private readonly LoggerInterface $logger
    ) {
    }

    public function verify(string $challengeToken, string $assertionResponseJson): AdminAuthResultInterface
    {
        $ip = $this->clientIpResolver->resolve();
        $this->rateLimiter->checkFailures($ip);

        $claimedId = null;

        try {
            $claimedId = $this->ceremony->readClaimedCredentialId($assertionResponseJson);
            $storedCredential = $this->credentialRepository->getByCredentialId($claimedId);

            $assertion = $this->ceremony->verify(
                $this->relyingParty,
                $challengeToken,
                $assertionResponseJson,
                $storedCredential->getPublicKey()
            );

            $adminUser = $this->adminUserLoader->loadById($storedCredential->getAdminUserId());
            if ($adminUser === null) {
                throw new AuthenticationException(__('Admin user not found.'));
            }

            // A valid assertion proves possession of the authenticator and nothing about whether
            // this account may still sign in. Password login gets that from User::verifyIdentity();
            // passkey login gets it here, or a disabled administrator keeps their access.
            //
            // Before the credential is written, not after: a refused attempt should not leave a
            // fresh `last_used_at` behind suggesting the sign-in happened. It is also inside the
            // try, so the catch below counts it as a failure.
            $this->accountGuard->assertMayAuthenticate($adminUser);

            $storedCredential->setSignCount($assertion->record->counter);
            $storedCredential->setPublicKey($this->webauthnSerializer->serializeRecord($assertion->record));
            $storedCredential->setLastUsedAt(date('Y-m-d H:i:s'));
            $this->credentialRepository->save($storedCredential);

            $this->rateLimiter->resetFailures($ip);

            return new AdminAuthResult(
                adminUserId: (int) $adminUser->getId(),
                username: (string) $adminUser->getUsername(),
                userVerified: $assertion->userVerified
            );
        } catch (AuthenticationException $e) {
            $this->rateLimiter->recordFailure($ip);
            $this->logRefusal($e, $claimedId, $ip);
            throw $e;
        } catch (\Exception $e) {
            $this->rateLimiter->recordFailure($ip);
            $this->logRefusal($e, $claimedId, $ip);
            throw new AuthenticationException(__('Passkey verification failed.'));
        }
    }

    /**
     * The caller only ever sees a 401, so the reason has to land in the log or a refused passkey
     * cannot be diagnosed (credential lookup miss, bad signature, disabled account).
     *
     * @param \Throwable $e
     * @param string|null $claimedId
     * @param string $ip
     * @return void
     */
    private function logRefusal(\Throwable $e, ?string $claimedId, string $ip): void
    {
        $this->logger->info('Admin passkey login refused', [
            'reason' => $e->getMessage(),
            'exception' => $e::class,
            'credential_id' => $claimedId,
            'ip' => $ip,
        ]);
    }
}
