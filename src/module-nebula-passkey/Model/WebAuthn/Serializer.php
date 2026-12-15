<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\WebAuthn;

use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;

class Serializer
{
    private ?SerializerInterface $instance = null;

    public function get(): SerializerInterface
    {
        if ($this->instance === null) {
            $factory = new WebauthnSerializerFactory(
                AttestationStatementSupportManager::create()
            );
            $this->instance = $factory->create();
        }
        return $this->instance;
    }

    /**
     * A stored credential, as it goes into `public_key`.
     *
     * `CredentialRecord`, not the `PublicKeyCredentialSource` subclass that webauthn-lib deprecated
     * in 5.3 and removes in 6. Both denormalizers are registered and the JSON is the same shape, so
     * rows written by either version read back either way.
     */
    public function serializeRecord(CredentialRecord $record): string
    {
        return $this->get()->serialize($record, 'json');
    }
}
