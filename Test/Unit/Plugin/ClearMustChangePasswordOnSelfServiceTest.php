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
use Nebula\Theme\Plugin\ClearMustChangePasswordOnSelfService;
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

        $this->plugin = new ClearMustChangePasswordOnSelfService(
            $this->repository,
            $this->createMock(LoggerInterface::class)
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
            $this->createMock(LoggerInterface::class)
        );

        self::assertTrue($plugin->afterChangePassword($this->subject(), true, 'gone@example.com'));
    }
}
