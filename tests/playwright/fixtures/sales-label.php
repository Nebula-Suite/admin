<?php

declare(strict_types=1);

/**
 * Nebula - the orders behind sales-label-actions.spec.ts.
 *
 *   php tests/playwright/fixtures/sales-label.php setup                (prints JSON)
 *   php tests/playwright/fixtures/sales-label.php teardown '<that JSON>'
 *
 * setup places a PayPal Express "Order" payment without authorisation, a UPS shipment with one
 * package and a placeholder label, an unshipped UPS order and a flat rate shipment. It points
 * PayPal at a closed local port, so Authorize cannot reach the gateway. teardown removes the
 * orders and the product and restores the settings.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;

const SKU = 'nebula-pw-label';
// Core offers Authorize only under the "Order" payment action, and labels only for an active carrier.
const SETTINGS = [
    'payment/paypal_express/payment_action' => 'Order',
    'carriers/ups/active' => '1',
    'paypal/wpp/use_proxy' => '1',
    'paypal/wpp/proxy_host' => '127.0.0.1',
    'paypal/wpp/proxy_port' => '9',
];

[, $mode, $snapshotJson] = $argv + [null, '', ''];
if (!in_array($mode, ['setup', 'teardown'], true)) {
    fwrite(STDERR, "usage: sales-label.php setup | teardown '<json>'\n");
    exit(2);
}

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');

$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$table = static fn (string $name): string => $resource->getTableName($name);
$config = $om->get(\Magento\Framework\App\Config\Storage\WriterInterface::class);
$products = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
$flushConfig = static fn () => $om->get(\Magento\Framework\App\Cache\TypeListInterface::class)->cleanType('config');

if ($mode === 'teardown') {
    $snapshot = json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR);
    foreach ($snapshot['orders'] as $orderId) {
        foreach (['sales_order_grid', 'sales_shipment_grid'] as $grid) {
            $db->delete($table($grid), [($grid === 'sales_order_grid' ? 'entity_id' : 'order_id') . ' = ?' => (int) $orderId]);
        }
        $db->delete($table('sales_order'), ['entity_id = ?' => (int) $orderId]);
    }
    $db->delete($table('inventory_reservation'), ['sku = ?' => SKU]);
    $om->get(\Magento\Framework\Registry::class)->register('isSecureArea', true);
    $products->deleteById(SKU);
    foreach (SETTINGS as $path => $unused) {
        $config->delete($path);
    }
    foreach ($snapshot['config'] as $path => $value) {
        $config->save($path, $value);
    }
    $flushConfig();
    echo "removed\n";
    exit(0);
}

$previous = $db->fetchPairs(
    $db->select()->from($table('core_config_data'), ['path', 'value'])
        ->where('scope = ?', 'default')->where('path IN (?)', array_keys(SETTINGS))
);
foreach (SETTINGS as $path => $value) {
    $config->save($path, $value);
}
$flushConfig();

$store = $om->get(\Magento\Store\Model\StoreManagerInterface::class)->getStore('default');
$om->get(\Magento\Store\Model\StoreManagerInterface::class)->setCurrentStore($store->getId());

$product = $om->create(\Magento\Catalog\Model\Product::class);
if (!$product->getIdBySku(SKU)) {
    $product->setTypeId('simple')->setAttributeSetId($product->getDefaultAttributeSetId())
        ->setWebsiteIds([(int) $store->getWebsiteId()])->setName('Nebula Playwright Parcel')->setSku(SKU)
        ->setPrice(10)->setWeight(1)->setStatus(1)->setVisibility(4)
        ->setStockData(['qty' => 100, 'is_in_stock' => 1]);
    $products->save($product);
    foreach (['cataloginventory_stock', 'inventory', 'catalog_product_price'] as $indexer) {
        $om->get(\Magento\Framework\Indexer\IndexerRegistry::class)->get($indexer)->reindexAll();
    }
}

$place = static function () use ($om, $store, $products) {
    $email = 'pw-label-' . bin2hex(random_bytes(4)) . '@example.invalid';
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

    return $om->create(\Magento\Quote\Api\CartManagementInterface::class)->submit($quote);
};
$useUps = static function ($order) use ($db, $table) {
    $db->update(
        $table('sales_order'),
        ['shipping_method' => 'ups_03', 'shipping_description' => 'UPS - Ground'],
        ['entity_id = ?' => $order->getId()]
    );
};
$ship = static function (int $orderId, ?array $package) use ($om) {
    $order = $om->create(\Magento\Sales\Model\Order::class)->load($orderId);
    $items = [];
    foreach ($order->getAllItems() as $item) {
        $items[$item->getId()] = 1;
    }
    $shipment = $om->get(\Magento\Sales\Model\Order\ShipmentFactory::class)->create($order, $items);
    $shipment->register();
    if ($package) {
        $itemId = array_key_first($items);
        $shipment->setPackages([1 => [
            'params' => $package,
            'items' => [$itemId => ['qty' => 1, 'customs_value' => 10, 'price' => 10, 'name' => 'Nebula Playwright Parcel',
                'weight' => 1, 'product_id' => $order->getItemById($itemId)->getProductId(), 'order_item_id' => $itemId]],
        ]]);
        $pdf = new \Zend_Pdf();
        $pdf->pages[] = $pdf->newPage(\Zend_Pdf_Page::SIZE_A4);
        $shipment->setShippingLabel($pdf->render());
    }
    $order->setIsInProcess(true);
    $om->create(\Magento\Framework\DB\Transaction::class)->addObject($shipment)->addObject($order)->save();

    return (int) $shipment->getId();
};

$paypal = $place();
$db->update($table('sales_order_payment'), ['method' => 'paypal_express'], ['parent_id = ?' => $paypal->getId()]);
$db->insert($table('sales_payment_transaction'), [
    'order_id' => $paypal->getId(),
    'payment_id' => $db->fetchOne('SELECT entity_id FROM ' . $table('sales_order_payment') . ' WHERE parent_id = ?', [$paypal->getId()]),
    'txn_id' => 'PW-' . $paypal->getId(),
    'txn_type' => 'order',
    'is_closed' => 0,
]);

$labelled = $place();
$useUps($labelled);
$labelShipment = $ship((int) $labelled->getId(), [
    'container' => '00', 'weight' => 1, 'customs_value' => 10, 'length' => 10, 'width' => 8, 'height' => 4,
    'weight_units' => 'LBS', 'dimension_units' => 'INCH', 'content_type' => '', 'content_type_other' => '',
]);

$unshipped = $place();
$useUps($unshipped);

$flat = $place();
$flatShipment = $ship((int) $flat->getId(), null);

echo json_encode([
    'paypalOrder' => (int) $paypal->getId(),
    'labelShipment' => $labelShipment,
    'unshippedOrder' => (int) $unshipped->getId(),
    'flatShipment' => $flatShipment,
    'orders' => array_map(static fn ($order) => (int) $order->getId(), [$paypal, $labelled, $unshipped, $flat]),
    'config' => $previous,
], JSON_THROW_ON_ERROR) . "\n";
