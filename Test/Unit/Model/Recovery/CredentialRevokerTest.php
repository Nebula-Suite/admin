<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Recovery;

use Magento\Framework\Event\ManagerInterface as EventManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;
use Nebula\Passkey\Api\V1\Data\AdminCredentialInterface;
use Nebula\Passkey\Api\V1\Data\CustomerCredentialInterface;
use Nebula\Passkey\Model\Recovery\CredentialRevoker;
use Nebula\Passkey\Model\Totp\RecoveryCodes;
use Nebula\Passkey\Model\TwoFactor\AdminPasskeyFactor;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;

/**
 * Taking somebody's authenticators away on their behalf.
 *
 * The reason this class exists is not offboarding, which deleting the account already handles. It
 * is that without it, turning on a second factor is a ONE-WAY DOOR: a customer who loses their
 * phone and their recovery codes has no route back into their account, the storefront has no help
 * desk that can verify identity out of band, and every other way in is gated by the factor they
 * cannot produce.
 *
 * Which makes the two properties below the ones that matter. It has to remove EVERYTHING, because a
 * half-cleared second factor is still a locked door. And it has to be LOUD, because it is the only
 * operation in this module that reduces the security of an account somebody else owns, and at scale
 * it is a downgrade attack: strip every administrator's passkey and the install is back to
 * passwords.
 */
class CredentialRevokerTest extends TestCase
{
    private const SUBJECT = 42;
    private const ACTOR = 7;

    private array $adminCredentials = [];
    private array $customerCredentials = [];
    private array $deletedAdmin = [];
    private array $deletedCustomer = [];
    private bool $secretRemoved = false;
    private bool $recoveryCodesRemoved = false;
    private array $events = [];
    private array $logged = [];

    /**
     * The control. Passkeys go, all of them, and the count is reported back so the admin is told
     * what happened rather than left guessing.
     */
    public function testRemovesEveryAdminPasskey(): void
    {
        $this->adminCredentials = [$this->adminCredential(1), $this->adminCredential(2)];

        $removed = $this->revoker()->revokeAdminPasskeys(self::SUBJECT, self::ACTOR);

        $this->assertSame(2, $removed);
        $this->assertSame([1, 2], $this->deletedAdmin);
    }

    public function testRemovesEveryCustomerPasskey(): void
    {
        $this->customerCredentials = [$this->customerCredential(11), $this->customerCredential(12)];

        $removed = $this->revoker()->revokeCustomerPasskeys(self::SUBJECT, self::ACTOR);

        $this->assertSame(2, $removed);
        $this->assertSame([11, 12], $this->deletedCustomer);
    }

    /**
     * Revoking somebody who had nothing is not an error. An administrator clearing an account
     * "just in case" should get a plain answer, not a failure that makes them wonder what broke.
     */
    public function testRevokingSomebodyWithNoPasskeysReportsZero(): void
    {
        $this->assertSame(0, $this->revoker()->revokeAdminPasskeys(self::SUBJECT, self::ACTOR));
    }

    /**
     * BOTH halves of the second factor, always.
     *
     * Leaving the recovery codes behind would leave a set of permanent, non-expiring keys attached
     * to an account whose owner has been told their second factor is gone. They would start working
     * again the moment anyone enrolled a new secret.
     */
    public function testResettingTwoStepClearsTheSecretAndTheRecoveryCodes(): void
    {
        $this->revoker()->resetCustomerTwoStep(self::SUBJECT, self::ACTOR);

        $this->assertTrue($this->secretRemoved, 'the TOTP secret was left behind');
        $this->assertTrue($this->recoveryCodesRemoved, 'the recovery codes were left behind');
    }

    /**
     * Every revocation is recorded, and records WHO did it. A log that said an account had been
     * cleared without saying by whom would be useless in the case this log exists for.
     */
    public function testEveryRevocationIsLoggedWithTheActor(): void
    {
        $this->adminCredentials = [$this->adminCredential(1)];

        $this->revoker()->revokeAdminPasskeys(self::SUBJECT, self::ACTOR);

        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString((string) self::ACTOR, $this->logged[0]);
        $this->assertStringContainsString((string) self::SUBJECT, $this->logged[0]);
    }

    /**
     * And dispatches an event, so an install that keeps an audit trail can record it without
     * patching this module. Asserted on the payload, because a bare event name would tell a
     * listener nothing it could act on.
     */
    public function testEveryRevocationDispatchesAnEventCarryingWhatHappened(): void
    {
        $this->customerCredentials = [$this->customerCredential(11)];

        $this->revoker()->revokeCustomerPasskeys(self::SUBJECT, self::ACTOR);

        $this->assertCount(1, $this->events);
        [$name, $payload] = $this->events[0];

        $this->assertSame('nebula_passkey_credentials_revoked', $name);
        $this->assertSame('customer', $payload['subject_type']);
        $this->assertSame(self::SUBJECT, $payload['subject_id']);
        $this->assertSame(self::ACTOR, $payload['acting_admin_user_id']);
        $this->assertSame(1, $payload['passkeys_removed']);
        $this->assertFalse($payload['two_step_reset']);
    }

    /**
     * A two-step reset announces itself as one. A listener that could not tell a passkey revocation
     * from a second-factor reset would be recording the wrong thing in an audit trail.
     */
    public function testATwoStepResetIsAnnouncedAsSuch(): void
    {
        $this->revoker()->resetCustomerTwoStep(self::SUBJECT, self::ACTOR);

        [, $payload] = $this->events[0];
        $this->assertTrue($payload['two_step_reset']);
    }

    /**
     * Admin and customer revocation must not reach into each other's store. They are different
     * tables holding different people who happen to share an integer, and a revoker that crossed
     * between them would clear the wrong account.
     */
    public function testRevokingAnAdminLeavesCustomerCredentialsAlone(): void
    {
        $this->adminCredentials = [$this->adminCredential(1)];
        $this->customerCredentials = [$this->customerCredential(11)];

        $this->revoker()->revokeAdminPasskeys(self::SUBJECT, self::ACTOR);

        $this->assertSame([1], $this->deletedAdmin);
        $this->assertSame([], $this->deletedCustomer, 'a customer credential was deleted too');
    }

    private function revoker(): CredentialRevoker
    {
        $adminRepo = $this->createStub(AdminCredentialRepositoryInterface::class);
        $adminRepo->method('getByAdminUserId')->willReturnCallback(fn () => $this->adminCredentials);
        $adminRepo->method('delete')->willReturnCallback(function ($credential) {
            $this->deletedAdmin[] = $credential->getEntityId();
            return true;
        });

        $customerRepo = $this->createStub(CustomerCredentialRepositoryInterface::class);
        $customerRepo->method('getByCustomerId')->willReturnCallback(fn () => $this->customerCredentials);
        $customerRepo->method('delete')->willReturnCallback(function ($credential) {
            $this->deletedCustomer[] = $credential->getEntityId();
            return true;
        });

        $storage = $this->createStub(TotpSecretStorage::class);
        $storage->method('remove')->willReturnCallback(function (): void {
            $this->secretRemoved = true;
        });

        $codes = $this->createStub(RecoveryCodes::class);
        $codes->method('removeAll')->willReturnCallback(function (): void {
            $this->recoveryCodesRemoved = true;
        });

        $events = $this->createStub(EventManager::class);
        $events->method('dispatch')->willReturnCallback(function (string $name, array $data = []): void {
            $this->events[] = [$name, $data];
        });

        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(function (string|\Stringable $message): void {
            $this->logged[] = (string) $message;
        });

        return new CredentialRevoker($adminRepo, $customerRepo, $storage, $codes, $events, $logger, $this->createStub(AdminPasskeyFactor::class));
    }

    private function adminCredential(int $id): AdminCredentialInterface
    {
        $credential = $this->createStub(AdminCredentialInterface::class);
        $credential->method('getEntityId')->willReturn($id);

        return $credential;
    }

    private function customerCredential(int $id): CustomerCredentialInterface
    {
        $credential = $this->createStub(CustomerCredentialInterface::class);
        $credential->method('getEntityId')->willReturn($id);

        return $credential;
    }
}
