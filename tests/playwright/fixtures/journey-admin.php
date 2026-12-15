<?php

declare(strict_types=1);

/**
 * Creates or deletes the throwaway administrator of `specs/admin-first-login-journey.spec.ts`.
 *
 *   NEBULA_JOURNEY_PASSWORD='…' php fixtures/journey-admin.php create <username>
 *   php fixtures/journey-admin.php delete <username>
 *
 * The user has no second factor, so the spec meets the first-login journey of a fresh admin. It has
 * its own role, deleted after the user so no role is left without a member to explain it.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$state = $om->get(State::class);
$state->setAreaCode('adminhtml');

if ($state->getMode() !== State::MODE_DEVELOPER) {
    fwrite(STDERR, "REFUSING: this creates admin accounts and only runs in developer mode.\n");
    exit(1);
}

[$script, $action, $username] = array_pad($argv, 3, '');
if (!in_array($action, ['create', 'delete'], true) || !preg_match('/^journey_[a-z0-9_]{4,40}$/', $username)) {
    fwrite(STDERR, "Usage: journey-admin.php create|delete journey_<name>\n");
    exit(1);
}

$roleName = 'role.' . $username;
$user = $om->get(\Magento\User\Model\UserFactory::class)->create()->loadByUsername($username);
$role = $om->get(\Magento\Authorization\Model\RoleFactory::class)->create()->load($roleName, 'role_name');

if ($action === 'delete') {
    if ($user->getId()) {
        $user->delete();
    }
    if ($role->getId()) {
        $role->delete();
    }
    echo "deleted {$username}\n";
    exit(0);
}

$password = getenv('NEBULA_JOURNEY_PASSWORD') ?: '';
if (strlen($password) < 12) {
    fwrite(STDERR, "NEBULA_JOURNEY_PASSWORD must be set to at least 12 characters.\n");
    exit(1);
}

if (!$role->getId()) {
    $role->setName($roleName)
        ->setPid(0)
        ->setRoleType(\Magento\Authorization\Model\Acl\Role\Group::ROLE_TYPE)
        ->setUserType(\Magento\Authorization\Model\UserContextInterface::USER_TYPE_ADMIN)
        ->save();
}

$om->get(\Magento\Authorization\Model\RulesFactory::class)->create()
    ->setRoleId((int) $role->getId())
    ->setResources(['Magento_Backend::all'])
    ->saveRel();

$user->setData(array_merge($user->getData(), [
    'username' => $username,
    'firstname' => 'Journey',
    'lastname' => 'Admin',
    'email' => $username . '@qa.seed.test',
    'password' => $password,
    'password_confirmation' => $password,
    'interface_locale' => 'en_US',
    'is_active' => 1,
]));
$user->setRoleId((int) $role->getId());
$user->save();

echo "created {$username}\n";
