<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin;

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Api\AttributeInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Model\Customer\PasswordChangedInRequest;
use Nebula\Theme\Plugin\ClearMustChangePasswordOnSelfService;
use Nebula\Theme\Plugin\KeepMustChangePasswordCleared;
use Nebula\Theme\Setup\Patch\Data\AddMustChangePasswordAttribute;

/**
 * The half that lets the customer out.
 *
 * `ForceCustomerPasswordChange` traps a customer on the change-password form
 * until the flag comes down, so a failure here is not a cosmetic one: the
 * customer changes their password, the flag survives, and they are sent straight
 * back to the form they just completed, forever.
 */
class ClearMustChangePasswordOnSelfServiceTest extends TestCase
{
    private CustomerRepositoryInterface&MockObject $repository;
    private CustomerInterface&MockObject $customer;
    private ClearMustChangePasswordOnSelfService $plugin;
    private PasswordChangedInRequest $changed;

    /** @var array<string, mixed> */
    private array $written = [];

    private function build(bool $flagIsSet): void
    {
        $attribute = $this->createStub(AttributeInterface::class);
        $attribute->method('getValue')->willReturn($flagIsSet ? '1' : '0');

        $this->customer = $this->createMock(CustomerInterface::class);
        $this->customer->method('getId')->willReturn(42);
        $this->customer->method('getCustomAttribute')->willReturnCallback(
            static fn (string $code): ?AttributeInterface =>
                $code === AddMustChangePasswordAttribute::ATTRIBUTE ? $attribute : null
        );
        $this->customer->method('setCustomAttribute')->willReturnCallback(
            function (string $code, $value): CustomerInterface {
                $this->written[$code] = $value;
                return $this->customer;
            }
        );

        $this->repository = $this->createMock(CustomerRepositoryInterface::class);
        $this->repository->method('getById')->willReturn($this->customer);
        $this->repository->method('get')->willReturn($this->customer);

        $this->changed = new PasswordChangedInRequest();
        $this->plugin = new ClearMustChangePasswordOnSelfService(
            $this->repository,
            $this->createMock(LoggerInterface::class),
            $this->changed
        );
    }

    private function subject(): AccountManagementInterface
    {
        return $this->createStub(AccountManagementInterface::class);
    }

    public function testAChangeByIdTakesTheFlagDown(): void
    {
        $this->build(true);
        $this->repository->expects(self::once())->method('save');

        self::assertTrue($this->plugin->afterChangePasswordById($this->subject(), true, 42));
        self::assertSame(0, $this->written[AddMustChangePasswordAttribute::ATTRIBUTE]);
    }

    public function testAChangeByEmailTakesTheFlagDown(): void
    {
        $this->build(true);
        $this->repository->expects(self::once())->method('save');

        self::assertTrue($this->plugin->afterChangePassword($this->subject(), true, 'jane@example.com'));
        self::assertSame(0, $this->written[AddMustChangePasswordAttribute::ATTRIBUTE]);
    }

    /**
     * A refused change is not a change. Clearing on a false result would let a
     * customer escape the gate by submitting the wrong current password.
     */
    public function testAFailedChangeLeavesTheFlagUp(): void
    {
        $this->build(true);
        $this->repository->expects(self::never())->method('save');

        self::assertFalse($this->plugin->afterChangePasswordById($this->subject(), false, 42));
        self::assertSame([], $this->written);
    }

    /**
     * Every self-service password change on the store passes through here, and
     * almost none of them concern a customer with the flag. Saving the customer
     * each time would be a write per password change for no reason.
     */
    public function testACustomerWithoutTheFlagIsNotSaved(): void
    {
        $this->build(false);
        $this->repository->expects(self::never())->method('save');

        self::assertTrue($this->plugin->afterChangePasswordById($this->subject(), true, 42));
    }

    /**
     * The password has already changed by the time this runs. Whatever happens
     * to the flag, the result must come back unaltered rather than turning a
     * completed change into an error the customer sees.
     */
    public function testASaveFailureDoesNotEscape(): void
    {
        $this->build(true);
        $this->repository->method('save')->willThrowException(new \RuntimeException('database is away'));

        self::assertTrue($this->plugin->afterChangePasswordById($this->subject(), true, 42));
    }

    public function testAnUnknownEmailDoesNotEscape(): void
    {
        $this->build(true);
        $this->repository = $this->createMock(CustomerRepositoryInterface::class);
        $this->repository->method('get')->willThrowException(new NoSuchEntityException(__('gone')));

        $plugin = new ClearMustChangePasswordOnSelfService(
            $this->repository,
            $this->createMock(LoggerInterface::class),
            new PasswordChangedInRequest()
        );

        self::assertTrue($plugin->afterChangePassword($this->subject(), true, 'gone@example.com'));
    }

    /**
     * The forgot-password email ends in resetPassword(), and the password it
     * sets is the customer's own, so the flag comes down there too.
     */
    public function testAResetLinkTakesTheFlagDown(): void
    {
        $this->build(true);
        $this->repository->expects(self::once())->method('save');

        self::assertTrue($this->plugin->afterResetPassword($this->subject(), true, 'jane@example.com'));
        self::assertSame(0, $this->written[AddMustChangePasswordAttribute::ATTRIBUTE]);
        self::assertTrue($this->changed->has(42));
    }

    public function testAFailedResetLeavesTheFlagUp(): void
    {
        $this->build(true);
        $this->repository->expects(self::never())->method('save');

        self::assertFalse($this->plugin->afterResetPassword($this->subject(), false, 'jane@example.com'));
        self::assertFalse($this->changed->has(42));
    }

    /**
     * Core's EditPost builds the customer it
     * saves before the password changes and saves it afterwards, so that stale
     * copy carries flag = 1. After a successful change, the save guard has to
     * write 0 regardless.
     */
    public function testAStaleSaveLaterInTheRequestCannotPutTheFlagBack(): void
    {
        $this->build(true);
        $this->plugin->afterChangePassword($this->subject(), true, 'jane@example.com');

        $stale = $this->staleCandidate(42);
        (new KeepMustChangePasswordCleared($this->changed))
            ->beforeSave($this->createStub(CustomerRepositoryInterface::class), $stale['customer']);

        self::assertSame(0, $stale['written'][AddMustChangePasswordAttribute::ATTRIBUTE] ?? null);
    }

    /**
     * Even when the clear itself finds the flag already down (another process
     * got there first), the stale save must not raise it again.
     */
    public function testTheGuardHoldsEvenWhenTheClearFoundNothingToDo(): void
    {
        $this->build(false);
        $this->plugin->afterChangePasswordById($this->subject(), true, 42);

        $stale = $this->staleCandidate(42);
        (new KeepMustChangePasswordCleared($this->changed))
            ->beforeSave($this->createStub(CustomerRepositoryInterface::class), $stale['customer']);

        self::assertSame(0, $stale['written'][AddMustChangePasswordAttribute::ATTRIBUTE] ?? null);
    }

    public function testTheGuardLeavesEveryOtherCustomerAlone(): void
    {
        $this->build(true);
        $this->plugin->afterChangePasswordById($this->subject(), true, 42);

        $other = $this->staleCandidate(7);
        (new KeepMustChangePasswordCleared($this->changed))
            ->beforeSave($this->createStub(CustomerRepositoryInterface::class), $other['customer']);

        self::assertSame([], $other['written']->getArrayCopy());
    }

    public function testWithoutAPasswordChangeTheGuardDoesNothing(): void
    {
        $stale = $this->staleCandidate(42);
        (new KeepMustChangePasswordCleared(new PasswordChangedInRequest()))
            ->beforeSave($this->createStub(CustomerRepositoryInterface::class), $stale['customer']);

        self::assertSame([], $stale['written']->getArrayCopy());
    }

    /**
     * @param int $id
     * @return array{customer: CustomerInterface, written: \ArrayObject<string, mixed>}
     */
    private function staleCandidate(int $id): array
    {
        $written = new \ArrayObject();
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getId')->willReturn($id);
        $customer->method('setCustomAttribute')->willReturnCallback(
            static function (string $code, $value) use ($written, $customer): CustomerInterface {
                $written[$code] = $value;
                return $customer;
            }
        );

        return ['customer' => $customer, 'written' => $written];
    }
}
