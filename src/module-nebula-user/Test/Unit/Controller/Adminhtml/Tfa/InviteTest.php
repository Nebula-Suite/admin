<?php

declare(strict_types=1);

namespace Nebula\User\Test\Unit\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\TwoFactorAuth\Api\UserConfigRequestManagerInterface;
use Magento\User\Model\ResourceModel\User\Collection as UserCollection;
use Magento\User\Model\ResourceModel\User\CollectionFactory as UserCollectionFactory;
use Magento\User\Model\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\User\Controller\Adminhtml\Tfa\Invite;

/**
 * The invitation reuses core's sender, so what is worth pinning here is the
 * judgement this controller adds on top of it: who gets skipped, and what an
 * administrator is told when one recipient in a batch cannot be invited.
 */
final class InviteTest extends TestCase
{
    private UserConfigRequestManagerInterface&\PHPUnit\Framework\MockObject\MockObject $requestManager;
    private MessageManagerInterface&\PHPUnit\Framework\MockObject\MockObject $messageManager;

    /** @var list<array{0:string,1:string}> */
    private array $messages = [];

    /**
     * @param array<int, string> $users user id => username
     */
    private function controller(array $users, array $postedIds, ?AuthorizationInterface $authorization = null): Invite
    {
        $models = [];
        foreach ($users as $id => $username) {
            $user = $this->createStub(User::class);
            $user->method('getId')->willReturn($id);
            $user->method('getUserName')->willReturn($username);
            $models[] = $user;
        }

        $collection = $this->createStub(UserCollection::class);
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator($models));

        $collectionFactory = $this->createStub(UserCollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $key === 'ids' ? $postedIds : $default
        );

        $this->messageManager = $this->createMock(MessageManagerInterface::class);
        foreach (['addSuccessMessage' => 'success', 'addErrorMessage' => 'error', 'addNoticeMessage' => 'notice'] as $method => $type) {
            $this->messageManager->method($method)->willReturnCallback(
                function (mixed $message) use ($type): MessageManagerInterface {
                    $this->messages[] = [$type, (string) $message];
                    return $this->messageManager;
                }
            );
        }

        $redirect = $this->createStub(Redirect::class);
        $redirect->method('setPath')->willReturnSelf();
        $redirectFactory = $this->createStub(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($redirect);

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);
        $context->method('getMessageManager')->willReturn($this->messageManager);
        $context->method('getResultRedirectFactory')->willReturn($redirectFactory);
        $context->method('getAuthorization')->willReturn($authorization ?? $this->createStub(AuthorizationInterface::class));

        $this->requestManager = $this->createMock(UserConfigRequestManagerInterface::class);

        return new Invite(
            $context,
            $this->requestManager,
            $collectionFactory,
            $this->createStub(LoggerInterface::class)
        );
    }

    private function messagesOfType(string $type): array
    {
        return array_values(array_map(
            static fn (array $m): string => $m[1],
            array_filter($this->messages, static fn (array $m): bool => $m[0] === $type)
        ));
    }

    /**
     * @return array<string, array{list<string>, bool}>
     */
    public static function rights(): array
    {
        return [
            'users and two-step' => [['Magento_User::acl_users', 'Magento_TwoFactorAuth::tfa'], true],
            'users only' => [['Magento_User::acl_users'], false],
            'two-step only' => [['Magento_TwoFactorAuth::tfa'], false],
            'neither' => [[], false],
        ];
    }

    /**
     * Core's own action on somebody else's second factor, `Tfa\Reset`, asks for both rights.
     *
     * @param list<string> $held
     */
    #[DataProvider('rights')]
    public function testInvitingAsksForTheSameRightsAsCoresReset(array $held, bool $allowed): void
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $right): bool => in_array($right, $held, true)
        );

        $isAllowed = new \ReflectionMethod(Invite::class, '_isAllowed');

        self::assertSame($allowed, $isAllowed->invoke($this->controller([], [], $authorization)));
    }

    public function testAnAdministratorWhoStillNeedsTwoFactorIsInvited(): void
    {
        $controller = $this->controller([7 => 'alice'], ['7']);
        $this->requestManager->method('isConfigurationRequiredFor')->willReturn(true);
        $this->requestManager->expects(self::once())->method('sendConfigRequestTo');

        $controller->execute();

        self::assertSame(
            ['Invited 1 administrator(s) to set up two-step verification.'],
            $this->messagesOfType('success')
        );
    }

    /**
     * Somebody who has already enrolled must not be mailed. Inviting them would
     * tell them to redo something that is done, and on a grid-wide selection it
     * would mail the whole estate every time.
     */
    public function testAnAdministratorWhoHasAlreadyEnrolledIsNotInvited(): void
    {
        $controller = $this->controller([7 => 'alice'], ['7']);
        $this->requestManager->method('isConfigurationRequiredFor')->willReturn(false);
        $this->requestManager->expects(self::never())->method('sendConfigRequestTo');

        $controller->execute();

        self::assertSame([], $this->messagesOfType('success'));
        self::assertSame(
            ['1 of the selected administrators had already set it up and were not invited.'],
            $this->messagesOfType('notice')
        );
    }

    /**
     * Ten of the shipped role templates could not reach the 2FA screen at all
     * (#287), so this refusal is the expected case rather than an edge one. The
     * batch must survive it and the message must name who could not be invited.
     */
    public function testARecipientWhoseRoleCannotConfigureTwoFactorIsNamedAndTheBatchContinues(): void
    {
        $controller = $this->controller([7 => 'alice', 8 => 'bob'], ['7', '8']);
        $this->requestManager->method('isConfigurationRequiredFor')->willReturn(true);
        $this->requestManager->method('sendConfigRequestTo')->willReturnCallback(
            static function (User $user): void {
                if ($user->getUserName() === 'alice') {
                    throw new AuthorizationException(__('nope'));
                }
            }
        );

        $controller->execute();

        self::assertSame(
            ['alice cannot be invited: their role is not allowed to configure two-step verification.'],
            $this->messagesOfType('error')
        );
        // bob still got his invitation.
        self::assertSame(
            ['Invited 1 administrator(s) to set up two-step verification.'],
            $this->messagesOfType('success')
        );
    }

    public function testAnEmptySelectionIsRefusedWithoutTouchingTheSender(): void
    {
        $controller = $this->controller([], []);
        $this->requestManager->expects(self::never())->method('sendConfigRequestTo');

        $controller->execute();

        self::assertSame(['Please select administrators to invite.'], $this->messagesOfType('error'));
    }
}
