<?php

declare(strict_types=1);

namespace Nebula\User\Test\Unit\Model\DataProvider;

use Magento\Authorization\Model\RoleFactory;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;
use Nebula\User\Model\DataProvider\AdminRoleProvider;

/**
 * Seeds the `admin_role_edit` form.
 *
 * Thin, but it carries one non-obvious contract: the role name is emitted twice,
 * under `rolename` and `role_name`. Stock's SaveRole controller reads
 * `rolename`, while the Nebula field is declared `role_name`, so dropping either
 * key looks harmless and produces a form that either renders empty or saves the
 * role with a blank name.
 */
class AdminRoleProviderTest extends TestCase
{
    /** @param array<string, mixed> $data */
    private function provider(array $data): AdminRoleProvider
    {
        $role = new class ($data) extends DataObject {
            public function getId(): mixed
            {
                return $this->_getData('role_id');
            }

            public function getRoleName(): mixed
            {
                return $this->_getData('role_name');
            }

            public function load(mixed $id): self
            {
                return $this;
            }
        };

        $factory = $this->createStub(RoleFactory::class);
        $factory->method('create')->willReturn($role);

        return new AdminRoleProvider($factory);
    }

    public function testTheRoleNameIsEmittedUnderBothKeys(): void
    {
        $data = $this->provider(['role_id' => 3, 'role_name' => 'Administrators'])
            ->getData([], ['entityId' => 3]);

        $this->assertSame('3', $data['role_id']);
        $this->assertSame('Administrators', $data['rolename'], 'the key stock SaveRole reads');
        $this->assertSame('Administrators', $data['role_name'], 'the key the Nebula field declares');
    }

    /** The create form has no role to load; the JSON `defaults` take over. */
    public function testTheCreateFormIsSeededWithNothing(): void
    {
        $this->assertSame([], $this->provider(['role_id' => 3])->getData([], []));
    }

    public function testAMissingRoleYieldsNothingRatherThanABlankNamedRole(): void
    {
        $this->assertSame([], $this->provider([])->getData([], ['entityId' => 404]));
    }
}
