<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Customer;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Api\SessionCleanerInterface;
use Magento\Customer\Model\Address;
use Magento\Customer\Model\AddressRegistry;
use Magento\Customer\Model\AuthenticationInterface;
use Magento\Customer\Model\Customer\CredentialsValidator;
use Magento\Customer\Model\CustomerRegistry;
use Magento\Customer\Model\Data\CustomerSecure;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\InputException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Model\Customer\PasswordChangedNotifier;
use Nebula\Theme\Model\Customer\PasswordPolicy;
use Nebula\Theme\Model\Customer\PasswordSetter;
use Nebula\Theme\Model\Customer\SetPasswordRequest;

/**
 * The write, and the four things the reference extension leaves out.
 *
 * These are the cases that would have caught it: sessions surviving the change,
 * the customer never being told, the account staying locked, and a password
 * reaching the hash without meeting the store's own policy.
 */
class PasswordSetterTest extends TestCase
{
    private const CUSTOMER_ID = 42;
    private const PASSWORD = 'Autumn2026!';

    private CustomerRepositoryInterface&MockObject $repository;
    private SessionCleanerInterface&MockObject $sessionCleaner;
    private AuthenticationInterface&MockObject $authentication;
    private PasswordChangedNotifier&MockObject $notifier;
    private PasswordPolicy&MockObject $policy;
    private CredentialsValidator&MockObject $credentialsValidator;
    private EventManager&MockObject $eventManager;
    private AddressRegistry&MockObject $addressRegistry;

    /** @var array<int, array<string, mixed>> */
    private array $dispatched = [];

    /**
     * @param list<int> $addressIds
     */
    private function setter(array $addressIds = []): PasswordSetter
    {
        $addresses = array_map(
            function (int $id): AddressInterface {
                $address = $this->createStub(AddressInterface::class);
                $address->method('getId')->willReturn($id);
                return $address;
            },
            $addressIds
        );

        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getId')->willReturn(self::CUSTOMER_ID);
        $customer->method('getEmail')->willReturn('jane@example.com');
        $customer->method('getAddresses')->willReturn($addresses);

        $this->repository = $this->createMock(CustomerRepositoryInterface::class);
        $this->repository->method('getById')->willReturn($customer);

        $secure = $this->createMock(CustomerSecure::class);
        $registry = $this->createStub(CustomerRegistry::class);
        $registry->method('retrieveSecureData')->willReturn($secure);

        $this->addressRegistry = $this->createMock(AddressRegistry::class);
        $this->sessionCleaner = $this->createMock(SessionCleanerInterface::class);
        $this->authentication = $this->createMock(AuthenticationInterface::class);
        $this->notifier = $this->createMock(PasswordChangedNotifier::class);
        $this->policy = $this->createMock(PasswordPolicy::class);
        $this->credentialsValidator = $this->createMock(CredentialsValidator::class);

        $this->eventManager = $this->createMock(EventManager::class);
        $this->eventManager->method('dispatch')->willReturnCallback(
            function (string $name, array $data = []): void {
                $this->dispatched[] = ['name' => $name, 'data' => $data];
            }
        );

        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('getHash')->willReturn('hashed');

        return new PasswordSetter(
            $this->policy,
            $this->notifier,
            $this->repository,
            $registry,
            $this->addressRegistry,
            $this->credentialsValidator,
            $this->sessionCleaner,
            $this->authentication,
            $encryptor,
            $this->eventManager,
            $this->createStub(LoggerInterface::class)
        );
    }

    private function request(bool $notify = true, bool $unlock = false): SetPasswordRequest
    {
        return new SetPasswordRequest(
            self::CUSTOMER_ID,
            self::PASSWORD,
            $notify,
            $unlock,
            7,
            'support.agent',
            '203.0.113.9'
        );
    }

    /**
     * Core's own changePasswordForCustomer() ends with this call. Without it a
     * session that was already signed in as the customer survives the change,
     * which is the scenario support is usually phoned about.
     */
    public function testDestroysEveryCustomerSessionExactlyOnce(): void
    {
        $setter = $this->setter();

        $this->sessionCleaner->expects(self::once())->method('clearFor')->with(self::CUSTOMER_ID);

        $setter->set($this->request());
    }

    public function testTellsTheCustomerWhenAsked(): void
    {
        $setter = $this->setter();

        $this->notifier->expects(self::once())->method('notify');

        self::assertTrue($setter->set($this->request(true)));
    }

    public function testDoesNotTellTheCustomerWhenNotAsked(): void
    {
        $setter = $this->setter();

        $this->notifier->expects(self::never())->method('notify');

        self::assertFalse($setter->set($this->request(false)));
    }

    /**
     * The password has already changed by the time the mail is attempted. A
     * transport failure must be reported as "not notified" rather than thrown,
     * or support goes looking for a write that happened.
     */
    public function testAMailFailureDoesNotUndoOrEscapeTheWrite(): void
    {
        $setter = $this->setter();

        $this->notifier->method('notify')->willThrowException(new \RuntimeException('smtp is down'));
        $this->repository->expects(self::once())->method('save');

        self::assertFalse($setter->set($this->request(true)));
        self::assertSame(PasswordSetter::EVENT_PASSWORD_SET, $this->dispatched[0]['name']);
    }

    public function testUnlocksOnlyWhenAsked(): void
    {
        $setter = $this->setter();
        $this->authentication->expects(self::never())->method('unlock');
        $setter->set($this->request(true, false));

        $setter = $this->setter();
        $this->authentication->expects(self::once())->method('unlock')->with(self::CUSTOMER_ID);
        $setter->set($this->request(true, true));
    }

    /**
     * The audit event is the Free/Pro seam, so what it may carry matters. It
     * names who did what to whom and never any password material.
     */
    public function testTheEventCarriesNoPasswordMaterial(): void
    {
        $setter = $this->setter();

        $setter->set($this->request(true, true));

        $payload = $this->dispatched[0]['data'];

        self::assertSame(self::CUSTOMER_ID, $payload['customer_id']);
        self::assertSame('support.agent', $payload['admin_username']);
        self::assertSame('203.0.113.9', $payload['remote_ip']);
        self::assertTrue($payload['sessions_cleared']);
        self::assertTrue($payload['unlocked']);

        foreach ($payload as $value) {
            self::assertNotSame(self::PASSWORD, $value);
            self::assertNotSame('hashed', $value);
        }
    }

    public function testAPasswordThatFailsThePolicyNeverReachesTheSave(): void
    {
        $setter = $this->setter();

        $this->policy->method('validate')->willThrowException(new InputException(__('too short')));
        $this->repository->expects(self::never())->method('save');
        $this->sessionCleaner->expects(self::never())->method('clearFor');

        $this->expectException(InputException::class);

        $setter->set($this->request());
    }

    public function testAPasswordEqualToTheEmailNeverReachesTheSave(): void
    {
        $setter = $this->setter();

        $this->credentialsValidator->method('checkPasswordDifferentFromEmail')
            ->willThrowException(new InputException(__('same as the email')));
        $this->repository->expects(self::never())->method('save');

        $this->expectException(InputException::class);

        $setter->set($this->request());
    }

    /**
     * Core disables address validation before a password-only save. Without it
     * a customer carrying a legacy address that no longer validates fails with
     * an error about an address nobody touched.
     */
    public function testDisablesAddressValidationBeforeSaving(): void
    {
        $setter = $this->setter([11, 12]);

        // setShouldIgnoreValidation is DataObject's magic setter, so there is no
        // real method to configure. __call is the seam it actually goes through.
        $addressModel = $this->createMock(Address::class);
        $addressModel->expects(self::exactly(2))
            ->method('__call')
            ->with('setShouldIgnoreValidation', [true]);

        $this->addressRegistry->expects(self::exactly(2))->method('retrieve')->willReturn($addressModel);

        $setter->set($this->request());
    }
}
