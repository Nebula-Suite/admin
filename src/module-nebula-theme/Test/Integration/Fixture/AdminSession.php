<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Integration\Fixture;

use Magento\Authorization\Model\Acl\Role\Group as RoleGroup;
use Magento\Authorization\Model\RoleFactory;
use Magento\Authorization\Model\RulesFactory;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\DataObject;
use Magento\Authorization\Model\UserContextInterface;
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\User\Model\UserFactory;

/**
 * Logs in an admin who holds every ACL resource, as the adminhtml area assumes.
 *
 * Nebula_Roles guards price and stock fields against the current admin, and fails closed when
 * the area is adminhtml and nobody is logged in. Fixtures that save products in that area need
 * a subject to authorise.
 */
final class AdminSession implements RevertibleDataFixtureInterface
{
    /**
     * @param array<string, mixed> $data
     */
    public function apply(array $data = []): ?DataObject
    {
        $om = Bootstrap::getObjectManager();
        $suffix = uniqid();

        $role = $om->get(RoleFactory::class)->create();
        $role->setName('fixture_role_' . $suffix)
            ->setPid(0)
            ->setRoleType(RoleGroup::ROLE_TYPE)
            ->setUserType((string) UserContextInterface::USER_TYPE_ADMIN)
            ->save();
        $om->get(RulesFactory::class)->create()
            ->setRoleId($role->getId())
            ->setResources(['Magento_Backend::all'])
            ->saveRel();

        $user = $om->get(UserFactory::class)->create();
        $user->setData([
            'username' => 'fixture_admin_' . $suffix,
            'firstname' => 'Fixture',
            'lastname' => 'Admin',
            'email' => 'fixture_admin_' . $suffix . '@example.com',
            'password' => 'Fixture-' . $suffix . '-1aA',
            'is_active' => 1,
            'role_id' => $role->getId(),
        ]);
        $user->save();

        $om->get(AuthSession::class)->setUser($user);

        return new DataObject(['user' => $user, 'role' => $role]);
    }

    public function revert(DataObject $data): void
    {
        $om = Bootstrap::getObjectManager();
        $om->get(AuthSession::class)->unsUser();
        $data->getData('user')->delete();
        $data->getData('role')->delete();
    }
}
