<?php

declare(strict_types=1);

/**
 * Nebula - the orders and the restricted admin behind sales-bulk-actions.spec.ts.
 *
 *   NEBULA_ACL_PASSWORD='...' NEBULA_ACL_TOTP_SECRET='...' php tests/playwright/fixtures/sales-bulk-actions.php setup   (prints JSON)
 *   php tests/playwright/fixtures/sales-bulk-actions.php status '<that JSON>'   (prints each order's state)
 *   php tests/playwright/fixtures/sales-bulk-actions.php teardown '<that JSON>'
 *
 * setup places three open orders and one that is complete, which allows no bulk action. Its user
 * may open the order list and hold orders, and has no right to cancel or unhold. teardown removes
 * all of it.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Sales\Model\Order;

const SKU = 'nebula-pw-bulk';
const USERNAME = 'pw_sales_bulk';
const RESOURCES = [
    'Magento_Backend::dashboard',
    'Magento_Sales::sales',
    'Magento_Sales::sales_operation',
    'Magento_Sales::sales_order',
    'Magento_Sales::actions',
    'Magento_Sales::actions_view',
    'Magento_Sales::hold',
    'Magento_TwoFactorAuth::tfa',
];
const GRIDS = [
    'sales_order_grid' => 'entity_id',
    'sales_invoice_grid' => 'order_id',
    'sales_shipment_grid' => 'order_id',
    'sales_creditmemo_grid' => 'order_id',
];

[, $mode, $snapshotJson] = $argv + [null, '', ''];
if (!in_array($mode, ['setup', 'status', 'teardown'], true)) {
    fwrite(STDERR, "usage: sales-bulk-actions.php setup | status | teardown '<json>'\n");
    exit(2);
}

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$appState = $om->get(State::class);
$appState->setAreaCode('adminhtml');
if ($appState->getMode() !== State::MODE_DEVELOPER) {
    fwrite(STDERR, "REFUSING: this creates an admin account and only runs in developer mode.\n");
    exit(1);
}

$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$table = static fn (string $name): string => $resource->getTableName($name);
$products = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
$removeAccount = static function () use ($om): void {
    $user = $om->get(\Magento\User\Model\UserFactory::class)->create()->loadByUsername(USERNAME);
    if ($user->getId()) {
        $user->delete();
    }
    $role = $om->get(\Magento\Authorization\Model\RoleFactory::class)->create()->load('role.' . USERNAME, 'role_name');
    if ($role->getId()) {
        $role->delete();
    }
};

if ($mode === 'status') {
    $states = [];
    foreach (json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR)['orders'] as $orderId) {
        $states[$orderId] = $db->fetchOne(
            'SELECT state FROM ' . $table('sales_order') . ' WHERE entity_id = ?',
            [(int) $orderId]
        );
    }
    echo json_encode($states, JSON_THROW_ON_ERROR) . "\n";
    exit(0);
}

if ($mode === 'teardown') {
    foreach (json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR)['orders'] as $orderId) {
        foreach (GRIDS as $grid => $column) {
            $db->delete($table($grid), [$column . ' = ?' => (int) $orderId]);
        }
        $db->delete($table('sales_order'), ['entity_id = ?' => (int) $orderId]);
    }
    $db->delete($table('inventory_reservation'), ['sku = ?' => SKU]);
    $om->get(\Magento\Framework\Registry::class)->register('isSecureArea', true);
    $products->deleteById(SKU);
    $removeAccount();
    echo "removed\n";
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
$role->setName('role.' . USERNAME)
    ->setPid(0)
    ->setRoleType(\Magento\Authorization\Model\Acl\Role\Group::ROLE_TYPE)
    ->setUserType(\Magento\Authorization\Model\UserContextInterface::USER_TYPE_ADMIN)
    ->save();
$om->get(\Magento\Authorization\Model\RulesFactory::class)->create()
    ->setRoleId((int) $role->getId())->setResources(RESOURCES)->saveRel();
$user = $om->get(\Magento\User\Model\UserFactory::class)->create();
$user->setData([
    'username' => USERNAME,
    'firstname' => 'Sales',
    'lastname' => 'Bulk',
    'email' => USERNAME . '@example.invalid',
    'password' => $password,
    'password_confirmation' => $password,
    'interface_locale' => 'en_US',
    'is_active' => 1,
]);
$user->setRoleId((int) $role->getId());
$user->save();
if ($secret !== '' && interface_exists(\Magento\TwoFactorAuth\Api\UserConfigManagerInterface::class)) {
    $google = \Magento\TwoFactorAuth\Model\Provider\Engine\Google::CODE;
    $om->get(\Magento\TwoFactorAuth\Model\Provider\Engine\Google::class)->setSharedSecret((int) $user->getId(), $secret);
    $tfa = $om->get(\Magento\TwoFactorAuth\Api\UserConfigManagerInterface::class);
    $tfa->addProviderConfig(
        (int) $user->getId(),
        $google,
        [\Magento\TwoFactorAuth\Api\UserConfigManagerInterface::ACTIVE_CONFIG_KEY => true]
    );
    $tfa->setDefaultProvider((int) $user->getId(), $google);
}

$stores = $om->get(\Magento\Store\Model\StoreManagerInterface::class);
$store = $stores->getStore('default');
$stores->setCurrentStore($store->getId());

$product = $om->create(\Magento\Catalog\Model\Product::class);
if (!$product->getIdBySku(SKU)) {
    $product->setTypeId('simple')->setAttributeSetId($product->getDefaultAttributeSetId())
        ->setWebsiteIds([(int) $store->getWebsiteId()])->setName('Nebula Playwright Bulk')->setSku(SKU)
        ->setPrice(10)->setWeight(1)->setStatus(1)->setVisibility(4)
        ->setStockData(['qty' => 100, 'is_in_stock' => 1]);
    $products->save($product);
    foreach (['cataloginventory_stock', 'inventory', 'catalog_product_price'] as $indexer) {
        $om->get(\Magento\Framework\Indexer\IndexerRegistry::class)->get($indexer)->reindexAll();
    }
}

$place = static function () use ($om, $store, $products): int {
    $email = 'pw-bulk-' . bin2hex(random_bytes(4)) . '@example.invalid';
    $quote = $om->get(\Magento\Quote\Model\QuoteFactory::class)->create();
    $quote->setStore($store)->setCustomerIsGuest(true)->setCustomerEmail($email);
    $quote->addProduct($products->get(SKU, false, (int) $store->getId(), true), 1);
    $address = ['firstname' => 'Nebula', 'lastname' => 'Playwright', 'street' => '1 Test Street', 'city' => 'Austin',
        'country_id' => 'US', 'region_id' => 57, 'postcode' => '73301', 'telephone' => '5550100', 'email' => $email];
    $quote->getBillingAddress()->addData($address);
    $quote->getShippingAddress()->addData($address)->setCollectShippingRates(true)->collectShippingRates()
        ->setShippingMethod('flatrate_flatrate');
    $quote->getPayment()->setQuote($quote)->setMethod('checkmo');
    $quote->collectTotals();
    $om->get(\Magento\Quote\Api\CartRepositoryInterface::class)->save($quote);

    return (int) $om->create(\Magento\Quote\Api\CartManagementInterface::class)->submit($quote)->getId();
};
$load = static fn (int $orderId): Order => $om->create(Order::class)->load($orderId);
$save = static function (...$objects) use ($om): void {
    $transaction = $om->create(\Magento\Framework\DB\Transaction::class);
    array_walk($objects, static fn ($object) => $transaction->addObject($object));
    $transaction->save();
};

$open = [$place(), $place(), $place()];
$complete = $place();
$order = $load($complete);
$invoice = $om->get(\Magento\Sales\Model\Service\InvoiceService::class)->prepareInvoice($order);
$invoice->setRequestedCaptureCase(\Magento\Sales\Model\Order\Invoice::CAPTURE_OFFLINE)->register();
$save($invoice, $order->setIsInProcess(true));
$order = $load($complete);
$items = array_fill_keys(array_keys($order->getItemsCollection()->getItems()), 1);
$shipment = $om->get(\Magento\Sales\Model\Order\ShipmentFactory::class)->create($order, $items);
$shipment->register();
$save($shipment, $order->setIsInProcess(true));

echo json_encode([
    'open' => $open,
    'complete' => $complete,
    'orders' => [...$open, $complete],
], JSON_THROW_ON_ERROR) . "\n";
