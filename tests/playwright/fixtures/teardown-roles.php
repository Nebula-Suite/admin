<?php

declare(strict_types=1);

/**
 * Removes everything seed-roles.php created.
 *
 * Written at the same time as the seeder rather than a week later, which is the
 * difference between a machine that can be put back and one that accumulates
 * admin accounts nobody remembers making.
 *
 * Deletes only the exact `demo.*` names the seeder owns — never a pattern match
 * against role or user tables, because "delete everything that looks like a demo
 * account" is how a real account with an unlucky name disappears.
 *
 * Usage, from the Magento root:
 *   php tests/playwright/fixtures/teardown-roles.php
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');

$mode = $om->get(State::class)->getMode();
if ($mode !== State::MODE_DEVELOPER) {
    fwrite(STDERR, "REFUSING: developer mode only (mode is \"{$mode}\").\n");
    exit(1);
}

/** Kept in step with seed-roles.php by hand; the list is short and explicit. */
const DEMO_SUFFIXES = [
    'developer', 'owner', 'manager', 'merchandiser', 'content',
    'sales', 'supervisor', 'service', 'finance', 'analyst',
];

$roleFactory = $om->get(\Magento\Authorization\Model\RoleFactory::class);
$userFactory = $om->get(\Magento\User\Model\UserFactory::class);

$removedUsers = 0;
$removedRoles = 0;

foreach (DEMO_SUFFIXES as $suffix) {
    $name = 'demo.' . $suffix;

    $user = $userFactory->create();
    $user->loadByUsername($name);
    if ($user->getId()) {
        $user->delete();
        $removedUsers++;
    }

    $role = $roleFactory->create();
    $role->load($name, 'role_name');
    if ($role->getId()) {
        // Deleting the role drops its authorization_rule rows too.
        $role->delete();
        $removedRoles++;
    }
}

printf("Removed %d demo user(s) and %d demo role(s).\n", $removedUsers, $removedRoles);
