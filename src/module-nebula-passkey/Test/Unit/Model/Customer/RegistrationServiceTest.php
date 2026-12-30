<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Customer;

use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;
use Nebula\Passkey\Model\Ceremony\RegistrationCeremony;
use Nebula\Passkey\Model\Config\StorefrontRelyingParty;
use Nebula\Passkey\Model\Customer\CustomerLoader;
use Nebula\Passkey\Model\Customer\RegistrationService;
use Nebula\Passkey\Model\CustomerCredential;
use Nebula\Passkey\Model\CustomerCredentialFactory;
use Nebula\Passkey\Model\UserHandle;
use Nebula\Passkey\Model\WebAuthn\Serializer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use Webauthn\CredentialRecord;
use Webauthn\TrustPath\EmptyTrustPath;

class RegistrationServiceTest extends TestCase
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

        $unsaved = $this->createStub(CustomerCredential::class);
        $unsaved->method('getEntityId')->willReturn(7);
        $stored = $this->createStub(CustomerCredential::class);
        $stored->method('getCreatedAt')->willReturn('2026-12-29 17:00:00');

        $factory = $this->createStub(CustomerCredentialFactory::class);
        $factory->method('create')->willReturn($unsaved);
        $repository = $this->createMock(CustomerCredentialRepositoryInterface::class);
        $repository->method('save')->willReturn($unsaved);
        $repository->expects(self::once())->method('getById')->with(7)->willReturn($stored);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($this->createStub(StoreInterface::class));

        $service = new RegistrationService(
            $repository,
            $factory,
            $this->createStub(CustomerLoader::class),
            $ceremony,
            $this->createStub(StorefrontRelyingParty::class),
            $this->createStub(UserHandle::class),
            $this->createStub(Serializer::class),
            $storeManager
        );

        $result = $service->verify(1, 'token', '{}', 'MacBook');

        self::assertSame('2026-12-29 17:00:00', $result->getCreatedAt());
    }
}
