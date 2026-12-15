<?php

declare(strict_types=1);

namespace Nebula\User\Test\Unit\Model\DataProvider;

use Magento\Framework\DataObject;
use Magento\User\Model\UserFactory;
use PHPUnit\Framework\TestCase;
use Nebula\User\Model\DataProvider\AdminUserProvider;

/**
 * What the admin user form is seeded with.
 *
 * Three things here can break quietly. A new user must default to active, or
 * every account created through this form arrives disabled. Role membership has
 * two sources and the fallback only runs when the first is empty. And the
 * provider must not hand the password hash to a form that renders its values
 * into HTML.
 */
class AdminUserProviderTest extends TestCase
{
    /**
     * The real `Authorization\Model\Role` maps `getId()` onto `role_id`; a bare
     * DataObject maps it onto `id`, so a fake that skips this passes the
     * fallback branch by accident and proves nothing.
     */
    private function role(?int $roleId): DataObject
    {
        return new class (['role_id' => $roleId]) extends DataObject {
            public function getId(): mixed
            {
                return $this->_getData('role_id');
            }
        };
    }

    /** @param array<string, mixed> $data */
    private function providerFor(array $data, mixed $role = null, mixed $roles = null): AdminUserProvider
    {
        $user = new class ($data, $role, $roles) extends DataObject {
            /** @param array<string, mixed> $data */
            public function __construct(array $data, private mixed $role, private mixed $roles)
            {
                parent::__construct($data);
            }

            public function getRole(): mixed
            {
                return $this->role;
            }

            public function getRoles(): mixed
            {
                return $this->roles ?? [];
            }

            public function load(mixed $id): self
            {
                return $this;
            }

            /**
             * These six are spelled out because `UserInterface`'s camelCase does
             * not match the column names: the real model reads `getUserName()`
             * from `username` and `getFirstName()` from `firstname`, whereas
             * DataObject's magic __call would look for `user_name` and
             * `first_name` and find nothing. A fake that leans on the magic
             * returns '' for every field and the mapping test passes vacuously.
             * Same for `getId()`, whose key is `user_id`, not `id`.
             */
            public function getId(): mixed
            {
                return $this->_getData('user_id');
            }

            public function getUserName(): mixed
            {
                return $this->_getData('username');
            }

            public function getFirstName(): mixed
            {
                return $this->_getData('firstname');
            }

            public function getLastName(): mixed
            {
                return $this->_getData('lastname');
            }

            public function getInterfaceLocale(): mixed
            {
                return $this->_getData('interface_locale');
            }

            public function getIsActive(): mixed
            {
                return $this->_getData('is_active');
            }
        };

        $factory = $this->createStub(UserFactory::class);
        $factory->method('create')->willReturn($user);

        return new AdminUserProvider($factory);
    }

    /**
     * Stock sets `is_active = 1` on a new user model. Without this the create
     * form opens with the toggle off and every account made here is born
     * disabled — which looks like a permissions bug, not a default.
     */
    public function testANewUserDefaultsToActive(): void
    {
        $data = $this->providerFor([])->getData([], []);

        $this->assertSame(['is_active' => '1'], $data);
    }

    public function testAMissingUserYieldsNothingRatherThanABlankForm(): void
    {
        $data = $this->providerFor([])->getData([], ['entityId' => 404]);

        $this->assertSame([], $data);
    }

    public function testAnExistingUserIsMappedOntoTheFormFields(): void
    {
        $data = $this->providerFor(
            [
                'user_id' => 7,
                'username' => 'ada',
                'firstname' => 'Ada',
                'lastname' => 'Lovelace',
                'email' => 'ada@example.com',
                'interface_locale' => 'en_GB',
                'is_active' => 1,
            ],
            $this->role(3)
        )->getData([], ['entityId' => 7]);

        $this->assertSame('ada', $data['username']);
        $this->assertSame('Ada', $data['firstname']);
        $this->assertSame('ada@example.com', $data['email']);
        $this->assertSame('en_GB', $data['interface_locale']);
        $this->assertSame('1', $data['is_active']);
    }

    /**
     * The form renders what it is given. A password hash arriving here would be
     * written into the page, so its absence is a security property rather than
     * an omission.
     */
    public function testThePasswordHashIsNeverReturned(): void
    {
        $data = $this->providerFor(
            ['user_id' => 7, 'username' => 'ada', 'password' => 'hunter2', 'rp_token' => 'secret-token'],
            $this->role(3)
        )->getData([], ['entityId' => 7]);

        $this->assertArrayNotHasKey('password', $data);
        $this->assertArrayNotHasKey('rp_token', $data);
        $this->assertSame(
            ['user_id', 'username', 'firstname', 'lastname', 'email', 'interface_locale', 'is_active', 'user_role'],
            array_keys($data),
            'the returned keys are an allowlist; anything new here reaches the rendered page'
        );
    }

    public function testTheRoleComesFromGetRoleWhenItHasOne(): void
    {
        $data = $this->providerFor(
            ['user_id' => 7],
            $this->role(3)
        )->getData([], ['entityId' => 7]);

        $this->assertSame('3', $data['user_role']);
    }

    /**
     * The documented fallback: `getRoles()` is only consulted when `getRole()`
     * gives nothing, so a user whose role arrives the other way still shows the
     * right radio selected.
     */
    public function testTheRoleFallsBackToTheFirstOfGetRoles(): void
    {
        $data = $this->providerFor(['user_id' => 7], null, [5, 9])->getData([], ['entityId' => 7]);

        $this->assertSame('5', $data['user_role']);
    }

    /** A role object with no id is as good as none, and must not win. */
    public function testAnEmptyRoleObjectDoesNotBeatTheFallback(): void
    {
        $data = $this->providerFor(['user_id' => 7], $this->role(null), [5])->getData([], ['entityId' => 7]);

        $this->assertSame('5', $data['user_role']);
    }

    public function testAUserWithNoRoleAtAllGetsAnEmptySelection(): void
    {
        $data = $this->providerFor(['user_id' => 7], null, [])->getData([], ['entityId' => 7]);

        $this->assertSame('', $data['user_role']);
    }
}
