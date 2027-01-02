<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model;

use Magento\Authorization\Model\ResourceModel\Role\Collection;
use Magento\Authorization\Model\ResourceModel\Role\CollectionFactory;
use Magento\Authorization\Model\Role;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Acl\Builder;
use Magento\Framework\Authorization\PolicyInterface;
use Magento\Framework\AuthorizationInterface;
use Nebula\Roles\Model\ActingUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActingUserTest extends TestCase
{
    private const RESOURCE = 'Nebula_Roles::product_price';

    /**
     * @return array<string, array{0: int|null, 1: int|null, 2: int|null}>
     */
    public static function signedIn(): array
    {
        return [
            'admin user' => [5, UserContextInterface::USER_TYPE_ADMIN, 5],
            'integration' => [5, UserContextInterface::USER_TYPE_INTEGRATION, 5],
            'customer' => [5, UserContextInterface::USER_TYPE_CUSTOMER, null],
            'guest' => [0, UserContextInterface::USER_TYPE_GUEST, null],
            'admin page before login' => [null, UserContextInterface::USER_TYPE_ADMIN, null],
            'script or cron' => [null, null, null],
        ];
    }

    #[DataProvider('signedIn')]
    public function testOnlyAUserWithARoleActs(?int $id, ?int $type, ?int $expected): void
    {
        self::assertSame($expected, $this->actingUser($id, $type)->getUserId());
    }

    #[DataProvider('signedIn')]
    public function testAJobBelongsToWhoQueuedIt(?int $id, ?int $type, ?int $expected): void
    {
        $user = $this->actingUser(null, null);

        self::assertSame($expected, $user->runJob($id, $type, $user->getUserId(...)));
        self::assertNull($user->getUserId());
    }

    public function testEachJobIsAskedForItsOwnRole(): void
    {
        $user = $this->actingUser(null, null, [5 => 50, 6 => 60], ['50']);
        $ask = static fn (): bool => $user->isAllowed(self::RESOURCE);

        self::assertTrue($user->runJob(5, 2, $ask));
        self::assertFalse($user->runJob(6, 2, $ask));
        self::assertTrue($user->runJob(5, 2, $ask));
        self::assertFalse($user->runJob(7, 2, $ask), 'A user without a role has no rights.');
    }

    public function testAFailedJobLeavesNoUserBehind(): void
    {
        $user = $this->actingUser(null, null);

        try {
            $user->runJob(5, 2, static fn () => throw new \RuntimeException('failed'));
            self::fail('The failure of the job was swallowed.');
        } catch (\RuntimeException) {
            self::assertNull($user->getUserId());
        }
    }

    public function testOutsideAJobTheSignedInUserIsAsked(): void
    {
        $user = $this->actingUser(5, 2, [], [], true);

        self::assertTrue($user->isAllowed(self::RESOURCE));
        self::assertFalse($user->runJob(6, 2, static fn (): bool => $user->isAllowed(self::RESOURCE)));
        self::assertTrue($user->isAllowed(self::RESOURCE));
    }

    /**
     * @param array<int, int> $roles role id by user id
     * @param string[] $allowedRoles
     */
    private function actingUser(
        ?int $id,
        ?int $type,
        array $roles = [],
        array $allowedRoles = [],
        bool $signedInAllowed = false
    ): ActingUser {
        $context = $this->createStub(UserContextInterface::class);
        $context->method('getUserId')->willReturn($id);
        $context->method('getUserType')->willReturn($type);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($signedInAllowed);

        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturnCallback(function () use ($roles): Collection {
            $roleId = null;
            $collection = $this->createStub(Collection::class);
            $collection->method('setUserFilter')->willReturnCallback(
                static function (int $userId) use ($roles, &$roleId, $collection): Collection {
                    $roleId = $roles[$userId] ?? null;

                    return $collection;
                }
            );
            $collection->method('getFirstItem')->willReturnCallback(function () use (&$roleId): Role {
                $role = $this->createStub(Role::class);
                $role->method('getId')->willReturn($roleId);

                return $role;
            });

            return $collection;
        });
        $policy = $this->createStub(PolicyInterface::class);
        $policy->method('isAllowed')->willReturnCallback(
            static fn (?string $roleId): bool => in_array($roleId, $allowedRoles, true)
        );

        return new ActingUser($context, $authorization, $factory, $policy, $this->createStub(Builder::class));
    }
}
