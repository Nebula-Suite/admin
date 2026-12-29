<?php

declare(strict_types=1);

/**
 * Nebula - a restricted admin and three order states, for sales-order-acl.spec.ts.
 *
 *   NEBULA_ACL_PASSWORD='...' NEBULA_ACL_TOTP_SECRET='...' php fixtures/order-acl.php setup   (prints JSON)
 *   php fixtures/order-acl.php teardown '<that JSON>'
 *
 * setup creates two roles, each with one user holding an activated two-step secret: one may view
 * orders and ship, the other may view and edit orders but not create them. It then picks three open orders without a shipment or invoice (placing the missing ones through the quote API when other specs have used them up): one stays as it
 * is (Invoice, Ship, Cancel, Hold), one is put on hold (Unhold) and one is marked paid (Credit
 * Memo). Only order columns change, and teardown writes the snapshot back and removes the users
 * and roles, so the install is as it was and the shared admins keep their sessions.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;

const BASE_RESOURCES = [
    'Magento_Backend::dashboard',
    'Magento_Sales::sales',
    'Magento_Sales::sales_operation',
    'Magento_Sales::sales_order',
    'Magento_Sales::actions',
    'Magento_Sales::actions_view',
    'Magento_TwoFactorAuth::tfa',
];
const ACCOUNTS = [
    'pw_order_acl' => ['Magento_Sales::ship'],
    'pw_order_acl_edit' => ['Magento_Sales::actions_edit'],
];
const ORDER_SKU = 'nebula-pw-product';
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
$removeAccounts = static function () use ($om): void {
    foreach (array_keys(ACCOUNTS) as $username) {
        $user = $om->get(\Magento\User\Model\UserFactory::class)->create()->loadByUsername($username);
        if ($user->getId()) {
            $user->delete();
        }
        $role = $om->get(\Magento\Authorization\Model\RoleFactory::class)->create()->load('role.' . $username, 'role_name');
        if ($role->getId()) {
            $role->delete();
        }
    }
};

if ($mode === 'teardown') {
    $snapshot = json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR);
    foreach ($snapshot['orders'] as $orderId => $columns) {
        $db->update($table('sales_order'), $columns, ['entity_id = ?' => (int) $orderId]);
        $db->update($table('sales_order_grid'), ['status' => $columns['status']], ['entity_id = ?' => (int) $orderId]);
    }
    $removeAccounts();
    echo "restored\n";
    exit(0);
}

$password = getenv('NEBULA_ACL_PASSWORD') ?: '';
$secret = getenv('NEBULA_ACL_TOTP_SECRET') ?: '';
if (strlen($password) < 12) {
    fwrite(STDERR, "NEBULA_ACL_PASSWORD must be set to at least 12 characters.\n");
    exit(1);
}

$removeAccounts();
foreach (ACCOUNTS as $username => $resources) {
    $role = $om->get(\Magento\Authorization\Model\RoleFactory::class)->create();
    $role->setName('role.' . $username)
        ->setPid(0)
        ->setRoleType(\Magento\Authorization\Model\Acl\Role\Group::ROLE_TYPE)
        ->setUserType(\Magento\Authorization\Model\UserContextInterface::USER_TYPE_ADMIN)
        ->save();
    $om->get(\Magento\Authorization\Model\RulesFactory::class)->create()
        ->setRoleId((int) $role->getId())
        ->setResources([...BASE_RESOURCES, ...$resources])
        ->saveRel();

    $user = $om->get(\Magento\User\Model\UserFactory::class)->create();
    $user->setData([
        'username' => $username,
        'firstname' => 'Order',
        'lastname' => 'Acl',
        'email' => $username . '@example.invalid',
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
}

$openOrderIds = static fn (): array => $db->fetchCol(
    'SELECT o.entity_id FROM ' . $table('sales_order') . ' o'
    . " WHERE o.state IN ('new', 'processing') AND o.is_virtual = 0"
    . ' AND NOT EXISTS (SELECT 1 FROM ' . $table('sales_shipment') . ' s WHERE s.order_id = o.entity_id)'
    . ' AND NOT EXISTS (SELECT 1 FROM ' . $table('sales_invoice') . ' i WHERE i.order_id = o.entity_id)'
    . ' ORDER BY o.entity_id LIMIT 3'
);

$ids = $openOrderIds();
if (count($ids) < 3) {
    // Other specs ship and invoice orders, so an install that has run them has none left. Place the
    // missing ones through the quote API (as seed.php does) and leave them: they are open orders,
    // so the next run finds them.
    $om->get(\Magento\Store\Model\StoreManagerInterface::class)->setCurrentStore(1);
    $guestCarts = $om->get(\Magento\Quote\Api\GuestCartManagementInterface::class);
    $guestItems = $om->get(\Magento\Quote\Api\GuestCartItemRepositoryInterface::class);
    $guestShipping = $om->get(\Magento\Checkout\Api\GuestShippingInformationManagementInterface::class);
    $guestPayment = $om->get(\Magento\Checkout\Api\GuestPaymentInformationManagementInterface::class);
    for ($n = count($ids); $n < 3; $n++) {
        $email = 'pw-order-acl-' . bin2hex(random_bytes(4)) . '@example.invalid';
        $cartId = $guestCarts->createEmptyCart();
        $item = $om->get(\Magento\Quote\Api\Data\CartItemInterfaceFactory::class)->create();
        $item->setQuoteId($cartId)->setSku(ORDER_SKU)->setQty(1);
        $guestItems->save($item);
        $address = $om->get(\Magento\Quote\Api\Data\AddressInterfaceFactory::class)->create();
        $address->setFirstname('Nebula')->setLastname('Playwright')->setEmail($email)
            ->setStreet(['1 Test Street'])->setCity('Amsterdam')->setPostcode('1011AA')
            ->setCountryId('NL')->setTelephone('0201234567');
        $info = $om->get(\Magento\Checkout\Api\Data\ShippingInformationInterfaceFactory::class)->create();
        $info->setShippingAddress($address)->setBillingAddress($address)
            ->setShippingCarrierCode('flatrate')->setShippingMethodCode('flatrate');
        $guestShipping->saveAddressInformation($cartId, $info);
        $payment = $om->get(\Magento\Quote\Api\Data\PaymentInterfaceFactory::class)->create();
        $payment->setMethod('checkmo');
        $guestPayment->savePaymentInformationAndPlaceOrder($cartId, $email, $payment, $address);
    }
    $ids = $openOrderIds();
}
if (count($ids) < 3) {
    $removeAccounts();
    fwrite(STDERR, "The install has no open orders and placing them failed (is " . ORDER_SKU . " seeded and salable?).\n");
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
