<?php

declare(strict_types=1);

/**
 * Nebula - a restricted admin and three order states, for sales-order-acl.spec.ts.
 *
 *   NEBULA_ACL_PASSWORD='...' NEBULA_ACL_TOTP_SECRET='...' php fixtures/order-acl.php setup   (prints JSON)
 *   php fixtures/order-acl.php teardown '<that JSON>'
 *
 * setup creates a role that may view orders and ship, and nothing else, with one user holding an
 * activated two-step secret. It then picks three open orders without a shipment: one stays as it
 * is (Invoice, Ship, Cancel, Hold), one is put on hold (Unhold) and one is marked paid (Credit
 * Memo). Only order columns change, and teardown writes the snapshot back and removes the user
 * and role, so the install is as it was and the shared admins keep their sessions.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;

const USERNAME = 'pw_order_acl';
const ROLE_NAME = 'role.pw_order_acl';
const RESOURCES = [
    'Magento_Backend::dashboard',
    'Magento_Sales::sales',
    'Magento_Sales::sales_operation',
    'Magento_Sales::sales_order',
    'Magento_Sales::actions',
    'Magento_Sales::actions_view',
    'Magento_Sales::ship',
    'Magento_TwoFactorAuth::tfa',
];
const ORDER_COLUMNS = [
    'state', 'status', 'hold_before_state', 'hold_before_status',
    'total_paid', 'base_total_paid', 'total_invoiced', 'base_total_invoiced',
];

[, $mode, $snapshotJson] = $argv + [null, '', ''];
if (!in_array($mode, ['setup', 'teardown'], true)) {
    fwrite(STDERR, "usage: order-acl.php setup | teardown '<json>'\n");
    exit(2);
}

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$appState = $om->get(State::class);
$appState->setAreaCode('adminhtml');

if ($appState->getMode() !== State::MODE_DEVELOPER) {
    fwrite(STDERR, "REFUSING: this creates an admin account and only runs in developer mode.\n");
    exit(1);
}

$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$table = static fn (string $name): string => $resource->getTableName($name);
$user = $om->get(\Magento\User\Model\UserFactory::class)->create()->loadByUsername(USERNAME);
$role = $om->get(\Magento\Authorization\Model\RoleFactory::class)->create()->load(ROLE_NAME, 'role_name');

$removeAccount = static function () use ($user, $role): void {
    if ($user->getId()) {
        $user->delete();
    }
    if ($role->getId()) {
        $role->delete();
    }
};

if ($mode === 'teardown') {
    $snapshot = json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR);
    foreach ($snapshot['orders'] as $orderId => $columns) {
        $db->update($table('sales_order'), $columns, ['entity_id = ?' => (int) $orderId]);
        $db->update($table('sales_order_grid'), ['status' => $columns['status']], ['entity_id = ?' => (int) $orderId]);
    }
    $removeAccount();
    echo "restored\n";
    exit(0);
}

$password = getenv('NEBULA_ACL_PASSWORD') ?: '';
$secret = getenv('NEBULA_ACL_TOTP_SECRET') ?: '';
if (strlen($password) < 12) {
    fwrite(STDERR, "NEBULA_ACL_PASSWORD must be set to at least 12 characters.\n");
    exit(1);
}

$removeAccount();
$role = $om->get(\Magento\Authorization\Model\RoleFactory::class)->create();
$role->setName(ROLE_NAME)
    ->setPid(0)
    ->setRoleType(\Magento\Authorization\Model\Acl\Role\Group::ROLE_TYPE)
    ->setUserType(\Magento\Authorization\Model\UserContextInterface::USER_TYPE_ADMIN)
    ->save();
$om->get(\Magento\Authorization\Model\RulesFactory::class)->create()
    ->setRoleId((int) $role->getId())
    ->setResources(RESOURCES)
    ->saveRel();

$user = $om->get(\Magento\User\Model\UserFactory::class)->create();
$user->setData([
    'username' => USERNAME,
    'firstname' => 'Order',
    'lastname' => 'Acl',
    'email' => USERNAME . '@example.invalid',
    'password' => $password,
    'password_confirmation' => $password,
    'interface_locale' => 'en_US',
    'is_active' => 1,
]);
$user->setRoleId((int) $role->getId());
$user->save();

if ($secret !== '' && interface_exists(\Magento\TwoFactorAuth\Api\UserConfigManagerInterface::class)) {
    $om->get(\Magento\TwoFactorAuth\Model\Provider\Engine\Google::class)->setSharedSecret((int) $user->getId(), $secret);
    $configManager = $om->get(\Magento\TwoFactorAuth\Api\UserConfigManagerInterface::class);
    $configManager->addProviderConfig(
        (int) $user->getId(),
        \Magento\TwoFactorAuth\Model\Provider\Engine\Google::CODE,
        [\Magento\TwoFactorAuth\Api\UserConfigManagerInterface::ACTIVE_CONFIG_KEY => true]
    );
    $configManager->setDefaultProvider((int) $user->getId(), \Magento\TwoFactorAuth\Model\Provider\Engine\Google::CODE);
}

$ids = $db->fetchCol(
    'SELECT o.entity_id FROM ' . $table('sales_order') . ' o'
    . " WHERE o.state IN ('new', 'processing') AND o.is_virtual = 0"
    . ' AND NOT EXISTS (SELECT 1 FROM ' . $table('sales_shipment') . ' s WHERE s.order_id = o.entity_id)'
    . ' AND NOT EXISTS (SELECT 1 FROM ' . $table('sales_invoice') . ' i WHERE i.order_id = o.entity_id)'
    . ' ORDER BY o.entity_id LIMIT 3'
);
if (count($ids) < 3) {
    $removeAccount();
    fwrite(STDERR, "The install needs three open orders without a shipment or invoice.\n");
    exit(1);
}
[$open, $held, $paid] = array_map('intval', $ids);

$orders = [];
foreach ([$open, $held, $paid] as $orderId) {
    $orders[$orderId] = $db->fetchRow(
        'SELECT ' . implode(', ', ORDER_COLUMNS) . ' FROM ' . $table('sales_order') . ' WHERE entity_id = ?',
        [$orderId]
    );
}

$db->update(
    $table('sales_order'),
    ['hold_before_state' => $orders[$held]['state'], 'hold_before_status' => $orders[$held]['status'], 'state' => 'holded', 'status' => 'holded'],
    ['entity_id = ?' => $held]
);
$db->update(
    $table('sales_order'),
    ['total_paid' => new Zend_Db_Expr('grand_total'), 'base_total_paid' => new Zend_Db_Expr('base_grand_total'),
     'total_invoiced' => new Zend_Db_Expr('grand_total'), 'base_total_invoiced' => new Zend_Db_Expr('base_grand_total')],
    ['entity_id = ?' => $paid]
);

echo json_encode(['open' => $open, 'held' => $held, 'paid' => $paid, 'orders' => $orders], JSON_THROW_ON_ERROR) . "\n";
