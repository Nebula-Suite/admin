<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Ceremony;

use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Passkey\Api\V1\PasskeyRelyingPartyInterface;
use Nebula\Passkey\Model\Challenge\Store as ChallengeStore;
use Nebula\Passkey\Model\WebAuthn\Serializer as WebauthnSerializer;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * The WebAuthn assertion ceremony, with no opinion about who is signing in.
 *
 * Shared by the admin login and the storefront login. What differs between them is the relying
 * party, which credential store is consulted, and what a successful assertion is allowed to do
 * afterwards. None of that is in here.
 */
class AuthenticationCeremony
{
    private const TIMEOUT_MS = 60000;

    public function __construct(
        private readonly ChallengeStore $challengeStore,
        private readonly WebauthnSerializer $webauthnSerializer
    ) {
    }

    /**
     * Start a ceremony.
     *
     * @param string[] $allowCredentialIds Base64. Empty means a discoverable-credential login,
     *                                     where the authenticator chooses.
     * @throws \JsonException
     */
    public function createOptions(PasskeyRelyingPartyInterface $relyingParty, array $allowCredentialIds): string
    {
        $challengeToken = bin2hex(random_bytes(16));

        $options = PublicKeyCredentialRequestOptions::create(
            challenge: random_bytes(32),
            rpId: $relyingParty->getId(),
            allowCredentials: array_values(array_map(
                static fn (string $id) => PublicKeyCredentialDescriptor::create(
                    PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                    (string) base64_decode($id, true)
                ),
                $allowCredentialIds
            )),
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_PREFERRED,
            timeout: self::TIMEOUT_MS
        );

        $serialized = $this->webauthnSerializer->get()->serialize($options, 'json', [
            AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
        ]);

        $this->challengeStore->save($challengeToken, $serialized);

        return json_encode([
            'challengeToken' => $challengeToken,
            'options' => json_decode($serialized),
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * The base64 credential ID an assertion claims, read before any verification happens.
     *
     * The caller needs it to find the stored record to verify against, which is a lookup and not a
     * trust decision: whatever this returns, the assertion still has to survive `verify()` below.
     *
     * @throws AuthenticationException
     */
    public function readClaimedCredentialId(string $assertionResponseJson): string
    {
        try {
            $credential = $this->webauthnSerializer->get()->deserialize(
                $assertionResponseJson,
                PublicKeyCredential::class,
                'json'
            );
        } catch (\Exception $e) {
            throw new AuthenticationException(__('Passkey verification failed.'));
        }

        if (!$credential->response instanceof AuthenticatorAssertionResponse) {
            throw new AuthenticationException(__('Invalid passkey response type.'));
        }

        return base64_encode($credential->rawId);
    }

    /**
     * Finish a ceremony.
     *
     * Returns the updated record, whose counter the caller must persist, alongside whether the
     * authenticator performed user verification. See AssertionResult for why the second matters.
     *
     * @param string $storedRecordJson The serialized CredentialRecord held for this credential.
     * @throws AuthenticationException
     */
    public function verify(
        PasskeyRelyingPartyInterface $relyingParty,
        string $challengeToken,
        string $assertionResponseJson,
        string $storedRecordJson
    ): AssertionResult {
        $storedOptionsJson = $this->challengeStore->consume($challengeToken);
        $serializer = $this->webauthnSerializer->get();

        try {
            $requestOptions = $serializer->deserialize(
                $storedOptionsJson,
                PublicKeyCredentialRequestOptions::class,
                'json'
            );

            $publicKeyCredential = $serializer->deserialize(
                $assertionResponseJson,
                PublicKeyCredential::class,
                'json'
            );

            if (!$publicKeyCredential->response instanceof AuthenticatorAssertionResponse) {
                throw new AuthenticationException(__('Invalid passkey response type.'));
            }

            // CredentialRecord, not the deprecated PublicKeyCredentialSource that webauthn-lib 6
            // removes. The parameter below is `credentialRecord`; it was once passed as
            // `publicKeyCredentialSource`, which matches no parameter and is therefore a PHP Error,
            // so no assertion was ever verified.
            $credentialRecord = $serializer->deserialize($storedRecordJson, CredentialRecord::class, 'json');

            $validator = AuthenticatorAssertionResponseValidator::create(
                (new CeremonyStepManagerFactory())->requestCeremony()
            );

            $updated = $validator->check(
                credentialRecord: $credentialRecord,
                authenticatorAssertionResponse: $publicKeyCredential->response,
                publicKeyCredentialRequestOptions: $requestOptions,
                host: $relyingParty->getId(),
                userHandle: $credentialRecord->userHandle
            );

            // Read off the SIGNED authenticator data, so it says what the authenticator did rather
            // than what we asked it for. Only reachable once check() has returned, which is what
            // makes the flag trustworthy: an unverified assertion never gets this far.
            return new AssertionResult(
                $updated,
                $publicKeyCredential->response->authenticatorData->isUserVerified()
            );
        } catch (AuthenticationException $e) {
            throw $e;
        } catch (LocalizedException | \Exception $e) {
            throw new AuthenticationException(__('Passkey verification failed.'));
        }
    }
}
