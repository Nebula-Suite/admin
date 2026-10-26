<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Ceremony;

use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Algorithm\Signature\RSA\RS256;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Passkey\Api\V1\PasskeyRelyingPartyInterface;
use Nebula\Passkey\Model\Challenge\Store as ChallengeStore;
use Nebula\Passkey\Model\WebAuthn\Serializer as WebauthnSerializer;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * The WebAuthn registration ceremony, with no opinion about who is registering.
 *
 * Split out of `Model\Registration\OptionsGenerator` and `Model\Registration\Verifier` on
 * 2026-08-06, when the storefront gained passkeys. Both areas run the identical ceremony: the only
 * things that differ are the relying party, where credentials are stored, and who the subject is.
 * Those are the caller's business; everything here is the specification.
 *
 * The alternative was a second copy for customers. The admin copy had shipped with a fatal API
 * mismatch, a `Host`-derived relying party and a replayable challenge, and every one of those would
 * have been copied along with it. One implementation means one place to be wrong, and one place
 * that is now tested.
 */
class RegistrationCeremony
{
    private const TIMEOUT_MS = 60000;

    public function __construct(
        private readonly ChallengeStore $challengeStore,
        private readonly WebauthnSerializer $webauthnSerializer
    ) {
    }

    /**
     * Start a ceremony: mint a challenge, store it, and return what the browser needs.
     *
     * The returned JSON is `{challengeToken, options}`. The token is the caller's handle on a
     * server-side row; the options are what `navigator.credentials.create()` is given.
     *
     * @throws \JsonException
     */
    public function createOptions(
        PasskeyRelyingPartyInterface $relyingParty,
        RegistrationRequest $request
    ): string {
        $challengeToken = bin2hex(random_bytes(16));

        $options = PublicKeyCredentialCreationOptions::create(
            rp: PublicKeyCredentialRpEntity::create(
                name: $relyingParty->getName(),
                id: $relyingParty->getId()
            ),
            user: PublicKeyCredentialUserEntity::create(
                name: $request->username,
                id: $request->userHandle,
                displayName: $request->displayName
            ),
            challenge: random_bytes(32),
            pubKeyCredParams: [
                PublicKeyCredentialParameters::createPk(ES256::ID),
                PublicKeyCredentialParameters::createPk(RS256::ID),
            ],
            authenticatorSelection: AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED,
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_PREFERRED
            ),
            timeout: self::TIMEOUT_MS,
            excludeCredentials: $this->describeCredentials($request->excludeCredentialIds),
            attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE
        );

        $serialized = $this->webauthnSerializer->get()->serialize($options, 'json', [
            AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
        ]);

        // The subject is stored WITH the challenge, so completing the ceremony cannot be pointed at
        // a different account than the one it was started for.
        $this->challengeStore->save($challengeToken, json_encode([
            'options' => $serialized,
            'subjectId' => $request->subjectId,
        ], JSON_THROW_ON_ERROR));

        return json_encode([
            'challengeToken' => $challengeToken,
            'options' => json_decode($serialized),
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * Finish a ceremony and return the credential record to store.
     *
     * @param int $subjectId Who the caller believes is registering. Checked against the subject
     *                       recorded when the challenge was issued.
     * @throws LocalizedException
     */
    public function verify(
        PasskeyRelyingPartyInterface $relyingParty,
        int $subjectId,
        string $challengeToken,
        string $attestationResponseJson
    ): CredentialRecord {
        $payload = json_decode($this->challengeStore->consume($challengeToken), true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($payload) || (int) ($payload['subjectId'] ?? 0) !== $subjectId) {
            throw new LocalizedException(__('Challenge does not match the current user.'));
        }

        $serializer = $this->webauthnSerializer->get();

        try {
            $creationOptions = $serializer->deserialize(
                $payload['options'],
                PublicKeyCredentialCreationOptions::class,
                'json'
            );

            $publicKeyCredential = $serializer->deserialize(
                $attestationResponseJson,
                PublicKeyCredential::class,
                'json'
            );

            if (!$publicKeyCredential->response instanceof AuthenticatorAttestationResponse) {
                throw new LocalizedException(__('Invalid attestation response type.'));
            }

            $validator = AuthenticatorAttestationResponseValidator::create(
                (new CeremonyStepManagerFactory())->creationCeremony()
            );

            return $validator->check(
                authenticatorAttestationResponse: $publicKeyCredential->response,
                publicKeyCredentialCreationOptions: $creationOptions,
                host: $relyingParty->getId()
            );
        } catch (LocalizedException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new LocalizedException(__('Passkey registration failed: %1', $e->getMessage()));
        }
    }

    /**
     * @param string[] $credentialIds Base64.
     * @return PublicKeyCredentialDescriptor[]
     */
    private function describeCredentials(array $credentialIds): array
    {
        return array_values(array_map(
            static fn (string $id) => PublicKeyCredentialDescriptor::create(
                PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                (string) base64_decode($id, true)
            ),
            $credentialIds
        ));
    }
}
