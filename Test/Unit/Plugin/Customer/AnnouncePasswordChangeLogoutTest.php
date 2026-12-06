<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Customer;

use Magento\Customer\Controller\Account\EditPost;
use Magento\Framework\Message\Factory as MessageFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\Customer\PasswordChangedInRequest;
use Nebula\Theme\Plugin\Customer\AnnouncePasswordChangeLogout;

/**
 * The login page says why the customer was signed out, only when it is true.
 */
class AnnouncePasswordChangeLogoutTest extends TestCase
{
    public function testAChangedPasswordLeavesALoginMessage(): void
    {
        $changed = new PasswordChangedInRequest();
        $changed->add(42);
        $messages = $this->createMock(ManagerInterface::class);
        $factory = $this->createMock(MessageFactory::class);
        $factory->expects(self::once())->method('create')
            ->with(MessageInterface::TYPE_SUCCESS, self::stringContains('new password'))
            ->willReturn($this->createStub(MessageInterface::class));
        $messages->expects(self::once())->method('addUniqueMessages');

        $result = new \stdClass();
        $plugin = new AnnouncePasswordChangeLogout($changed, $messages, $factory);

        self::assertSame($result, $plugin->afterExecute($this->createStub(EditPost::class), $result));
    }

    public function testAnEditWithoutAPasswordChangeAddsNothing(): void
    {
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::never())->method('addUniqueMessages');
        $factory = $this->createMock(MessageFactory::class);
        $factory->expects(self::never())->method('create');

        $result = new \stdClass();
        $plugin = new AnnouncePasswordChangeLogout(new PasswordChangedInRequest(), $messages, $factory);

        self::assertSame($result, $plugin->afterExecute($this->createStub(EditPost::class), $result));
    }
}
