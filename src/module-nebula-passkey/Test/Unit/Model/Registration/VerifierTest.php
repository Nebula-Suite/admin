<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Registration;

use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Model\AdminCredential;
use Nebula\Passkey\Model\AdminCredentialFactory;
use Nebula\Passkey\Model\Ceremony\RegistrationCeremony;
use Nebula\Passkey\Model\Config\AdminRelyingParty;
use Nebula\Passkey\Model\Registration\Verifier;
use Nebula\Passkey\Model\WebAuthn\Serializer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use Webauthn\CredentialRecord;
use Webauthn\TrustPath\EmptyTrustPath;

class VerifierTest extends TestCase
{
    public function testReturnsTheStoredCredentialWithItsCreationDate(): void
    {
        $record = CredentialRecord::create(
            'id',
            'public-key',
            [],
            'none',
            new EmptyTrustPath(),
            Uuid::v4(),
            'key',
            'handle',
            0
        );
        $ceremony = $this->createStub(RegistrationCeremony::class);
        $ceremony->method('verify')->willReturn($record);

        $unsaved = $this->createStub(AdminCredential::class);
        $unsaved->method('getEntityId')->willReturn(7);
        $stored = $this->createStub(AdminCredential::class);
        $stored->method('getCreatedAt')->willReturn('2026-12-29 17:00:00');

        $factory = $this->createStub(AdminCredentialFactory::class);
        $factory->method('create')->willReturn($unsaved);
        $repository = $this->createMock(AdminCredentialRepositoryInterface::class);
        $repository->method('save')->willReturn($unsaved);
        $repository->expects(self::once())->method('getById')->with(7)->willReturn($stored);

        $verifier = new Verifier(
            $repository,
            $factory,
            $ceremony,
            $this->createStub(Serializer::class),
            $this->createStub(AdminRelyingParty::class)
        );

        $result = $verifier->verify(1, 'token', '{}', 'MacBook');

        self::assertSame('2026-12-29 17:00:00', $result->getCreatedAt());
    }
}
