<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Customer;

use Magento\Framework\Exception\AuthenticationException;
use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;
use Nebula\Passkey\Model\Authentication\ClientIpResolver;
use Nebula\Passkey\Model\Authentication\RateLimiter;
use Nebula\Passkey\Model\Ceremony\AuthenticationCeremony;
use Nebula\Passkey\Model\Config\StorefrontRelyingParty;
use Nebula\Passkey\Model\WebAuthn\Serializer as WebauthnSerializer;

/**
 * Signing a customer in with an authenticator.
 *
 * The ceremony is the shared one. What is here is everything the specification does not decide:
 * which store the credential comes from, whether the account behind it may be signed in to right
 * now, and the failure counter.
 */
class AuthenticationService
{
    public function __construct(
        private readonly CustomerCredentialRepositoryInterface $credentialRepository,
        private readonly CustomerLoader $customerLoader,
        private readonly CustomerAccountGuard $accountGuard,
        private readonly AuthenticationCeremony $ceremony,
        private readonly StorefrontRelyingParty $relyingParty,
        private readonly WebauthnSerializer $webauthnSerializer,
        private readonly RateLimiter $rateLimiter,
        private readonly ClientIpResolver $clientIpResolver
    ) {
    }

    /**
     * Start a ceremony for a login form that may or may not have an email in it.
     *
     * An unknown address and a known address with no passkeys both produce an empty
     * `allowCredentials`, which is what keeps this from answering "does this account exist".
     */
    public function createOptions(?string $email = null): string
    {
        $this->rateLimiter->checkOptions($this->clientIpResolver->resolve());

        $customer = $email !== null && $email !== '' ? $this->customerLoader->findByEmail($email) : null;

        $allowed = [];
        if ($customer !== null) {
            $allowed = array_map(
                static fn ($credential) => $credential->getCredentialId(),
                $this->credentialRepository->getByCustomerId((int) $customer->getId())
            );
        }

        return $this->ceremony->createOptions($this->relyingParty, $allowed);
    }

    /**
     * @throws AuthenticationException
     */
    public function verify(string $challengeToken, string $assertionResponseJson): CustomerAuthResult
    {
        $ip = $this->clientIpResolver->resolve();
        $this->rateLimiter->checkFailures($ip);

        try {
            $claimedId = $this->ceremony->readClaimedCredentialId($assertionResponseJson);
            $credential = $this->credentialRepository->getByCredentialId($claimedId);

            $assertion = $this->ceremony->verify(
                $this->relyingParty,
                $challengeToken,
                $assertionResponseJson,
                $credential->getPublicKey()
            );

            $customer = $this->customerLoader->findById($credential->getCustomerId());
            if ($customer === null) {
                throw new AuthenticationException(__('Passkey verification failed.'));
            }

            // A valid assertion proves possession of the authenticator and nothing else. Locked,
            // unconfirmed and wrong-website are all decided here, before the counter is written, so
            // a refused attempt leaves no `last_used_at` suggesting the sign-in happened.
            $this->accountGuard->assertMayAuthenticate($customer, $credential);

            $credential->setSignCount($assertion->record->counter);
            $credential->setPublicKey($this->webauthnSerializer->serializeRecord($assertion->record));
            $credential->setLastUsedAt(date('Y-m-d H:i:s'));
            $this->credentialRepository->save($credential);

            $this->rateLimiter->resetFailures($ip);

            return new CustomerAuthResult($customer, $assertion->userVerified);
        } catch (AuthenticationException $e) {
            $this->rateLimiter->recordFailure($ip);
            throw $e;
        } catch (\Exception $e) {
            $this->rateLimiter->recordFailure($ip);
            throw new AuthenticationException(__('Passkey verification failed.'));
        }
    }
}
