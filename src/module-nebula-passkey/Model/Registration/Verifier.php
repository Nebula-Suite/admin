<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Registration;

use Magento\Framework\Exception\LocalizedException;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Api\V1\AdminRegistrationVerifierInterface;
use Nebula\Passkey\Api\V1\Data\AdminCredentialInterface;
use Nebula\Passkey\Model\AdminCredentialFactory;
use Nebula\Passkey\Model\Ceremony\RegistrationCeremony;
use Nebula\Passkey\Model\Config\AdminRelyingParty;
use Nebula\Passkey\Model\WebAuthn\Serializer as WebauthnSerializer;

/**
 * Finish a registration ceremony and store the administrator's new credential.
 *
 * The ceremony itself is `Model\Ceremony\RegistrationCeremony`, shared with the storefront. This
 * class is the admin's storage half: it decides what a credential row looks like and where it goes.
 */
class Verifier implements AdminRegistrationVerifierInterface
{
    public function __construct(
        private readonly AdminCredentialRepositoryInterface $credentialRepository,
        private readonly AdminCredentialFactory $credentialFactory,
        private readonly RegistrationCeremony $ceremony,
        private readonly WebauthnSerializer $webauthnSerializer,
        private readonly AdminRelyingParty $relyingParty
    ) {
    }

    /**
     * @throws LocalizedException
     */
    public function verify(
        int $adminUserId,
        string $challengeToken,
        string $attestationResponseJson,
        ?string $friendlyName = null
    ): AdminCredentialInterface {
        $record = $this->ceremony->verify(
            $this->relyingParty,
            $adminUserId,
            $challengeToken,
            $attestationResponseJson
        );

        $transports = !empty($record->transports)
            ? json_encode($record->transports, JSON_THROW_ON_ERROR)
            : null;

        /** @var \Nebula\Passkey\Model\AdminCredential $credential */
        $credential = $this->credentialFactory->create();
        $credential->setAdminUserId($adminUserId);
        $credential->setCredentialId(base64_encode($record->publicKeyCredentialId));
        $credential->setPublicKey($this->webauthnSerializer->serializeRecord($record));
        $credential->setUserHandle($record->userHandle ?? '');
        $credential->setSignCount($record->counter);
        $credential->setTransports($transports);
        $credential->setFriendlyName($friendlyName ?: $this->defaultName());
        $credential->setAaguid((string) $record->aaguid);

        $saved = $this->credentialRepository->save($credential);

        // The database fills created_at, so only a fresh read carries it.
        return $this->credentialRepository->getById($saved->getEntityId());
    }

    private function defaultName(): string
    {
        return 'Passkey ' . date('Y-m-d');
    }
}
