<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Customer;

use Magento\Customer\Model\AuthenticationInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\Customer\AccountUnlocker;

/**
 * The unlock write is one core call, and the point of the model is that it is
 * exactly that call and nothing around it — no password, no session teardown.
 */
class AccountUnlockerTest extends TestCase
{
    private AuthenticationInterface&MockObject $authentication;
    private AccountUnlocker $unlocker;

    protected function setUp(): void
    {
        $this->authentication = $this->createMock(AuthenticationInterface::class);
        $this->unlocker = new AccountUnlocker($this->authentication);
    }

    public function testItClearsTheLockForTheGivenCustomer(): void
    {
        $this->authentication->expects($this->once())->method('unlock')->with(42);

        $this->unlocker->unlock(42);
    }
}
