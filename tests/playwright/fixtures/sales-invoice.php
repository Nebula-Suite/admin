<?php

declare(strict_types=1);

/**
 * Nebula - the invoices behind sales-invoice-actions.spec.ts.
 *
 *   php tests/playwright/fixtures/sales-invoice.php setup <gateway port>      (prints JSON)
 *   php tests/playwright/fixtures/sales-invoice.php teardown '<that JSON>'
 *
 * setup places three orders authorised with PayPal Express, each with an invoice that is not captured,
 * and sends PayPal's calls to the spec's stand-in gateway on a local port. It also prints a certificate
 * for that gateway. teardown restores the settings and removes the orders and the product. A setup that
 * fails restores the settings itself.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Sales\Model\Order\Invoice;

const SKU = 'nebula-pw-invoice';
const SETTINGS = [
    'payment/paypal_express/payment_action' => 'Authorization',
    'payment/paypal_express/verify_peer' => '0',
    'paypal/wpp/sandbox_flag' => '1',
    'paypal/wpp/use_proxy' => '1',
    'paypal/wpp/proxy_host' => '127.0.0.1',
];
const PORT_PATH = 'paypal/wpp/proxy_port';

[, $mode, $argument] = $argv + [null, '', ''];
if (!in_array($mode, ['setup', 'teardown'], true) || $argument === '') {
    fwrite(STDERR, "usage: sales-invoice.php setup <port> | teardown '<json>'\n");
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
$paths = [...array_keys(SETTINGS), PORT_PATH];
$restore = static function (array $previous) use ($paths, $config, $flushConfig): void {
    foreach ($paths as $path) {
        $config->delete($path);
    }
    foreach ($previous as $path => $value) {
        $config->save($path, $value);
    }
    $flushConfig();
};

if ($mode === 'teardown') {
    $snapshot = json_decode($argument, true, 512, JSON_THROW_ON_ERROR);
    $restore($snapshot['config']);
    foreach ($snapshot['orders'] as $orderId) {
        $db->delete($table('sales_order_grid'), ['entity_id = ?' => (int) $orderId]);
        foreach (['sales_invoice_grid', 'sales_creditmemo_grid'] as $grid) {
            $db->delete($table($grid), ['order_id = ?' => (int) $orderId]);
        }
        $db->delete($table('sales_order'), ['entity_id = ?' => (int) $orderId]);
    }
    $db->delete($table('inventory_reservation'), ['sku = ?' => SKU]);
    $om->get(\Magento\Framework\Registry::class)->register('isSecureArea', true);
    $products->deleteById(SKU);
    echo "removed\n";
    exit(0);
}

$previous = $db->fetchPairs(
    $db->select()->from($table('core_config_data'), ['path', 'value'])
        ->where('scope = ?', 'default')->where('path IN (?)', $paths)
);
$complete = false;
// A failed setup hands the spec no snapshot, so no teardown follows. Runs on fatal errors too.
register_shutdown_function(static function () use (&$complete, $previous, $restore, $db): void {
    if ($complete) {
        return;
    }
    while ($db->getTransactionLevel() > 0) {
        $db->rollBack();
    }
    $restore($previous);
});
foreach (SETTINGS + [PORT_PATH => (string) (int) $argument] as $path => $value) {
    $config->save($path, $value);
}
$flushConfig();

$stores = $om->get(\Magento\Store\Model\StoreManagerInterface::class);
$store = $stores->getStore('default');
$stores->setCurrentStore($store->getId());

$product = $om->create(\Magento\Catalog\Model\Product::class);
if (!$product->getIdBySku(SKU)) {
    $product->setTypeId('simple')->setAttributeSetId($product->getDefaultAttributeSetId())
        ->setWebsiteIds([(int) $store->getWebsiteId()])->setName('Nebula Playwright Invoice')->setSku(SKU)
        ->setPrice(10)->setWeight(1)->setStatus(1)->setVisibility(4)
        ->setStockData(['qty' => 100, 'is_in_stock' => 1]);
    $products->save($product);
    foreach (['cataloginventory_stock', 'inventory', 'catalog_product_price'] as $indexer) {
        $om->get(\Magento\Framework\Indexer\IndexerRegistry::class)->get($indexer)->reindexAll();
    }
}

/** Places an authorised order for two pieces and returns its id. */
$place = static function () use ($om, $store, $products, $db, $table): int {
    $email = 'pw-invoice-' . bin2hex(random_bytes(4)) . '@example.invalid';
    $quote = $om->get(\Magento\Quote\Model\QuoteFactory::class)->create();
    $quote->setStore($store)->setCustomerIsGuest(true)->setCustomerEmail($email);
    $quote->addProduct($products->get(SKU, false, (int) $store->getId(), true), 2);
    $address = ['firstname' => 'Nebula', 'lastname' => 'Playwright', 'street' => '1 Test Street', 'city' => 'Austin',
        'country_id' => 'US', 'region_id' => 57, 'postcode' => '73301', 'telephone' => '5550100', 'email' => $email];
    $quote->getBillingAddress()->addData($address);
    $quote->getShippingAddress()->addData($address)->setCollectShippingRates(true)->collectShippingRates()
        ->setShippingMethod('flatrate_flatrate');
    $quote->getPayment()->setQuote($quote)->setMethod('checkmo');
    $quote->collectTotals();
    $om->get(\Magento\Quote\Api\CartRepositoryInterface::class)->save($quote);
    $order = $om->create(\Magento\Quote\Api\CartManagementInterface::class)->submit($quote);

    $orderId = (int) $order->getId();
    $transactionId = 'PW-AUTH-' . bin2hex(random_bytes(6));
    $db->update($table('sales_order_payment'), [
        'method' => 'paypal_express',
        'amount_authorized' => $order->getGrandTotal(),
        'base_amount_authorized' => $order->getBaseGrandTotal(),
        'last_trans_id' => $transactionId,
    ], ['parent_id = ?' => $orderId]);
    $db->insert($table('sales_payment_transaction'), [
        'order_id' => $orderId,
        'payment_id' => $order->getPayment()->getId(),
        'txn_id' => $transactionId,
        'txn_type' => 'authorization',
        'is_closed' => 0,
    ]);

    return $orderId;
};
/** Invoices that many pieces without capturing and returns the invoice id. */
$invoice = static function (int $orderId, int $qty) use ($om): int {
    $order = $om->create(\Magento\Sales\Model\Order::class)->load($orderId);
    $quantities = [];
    foreach ($order->getAllItems() as $item) {
        $quantities[$item->getId()] = $qty;
    }
    $invoice = $om->get(\Magento\Sales\Model\Service\InvoiceService::class)->prepareInvoice($order, $quantities);
    $invoice->setRequestedCaptureCase(Invoice::NOT_CAPTURE)->register();
    $order->setIsInProcess(true);
    $om->create(\Magento\Framework\DB\Transaction::class)->addObject($invoice)->addObject($order)->save();

    return (int) $invoice->getId();
};

$whole = $place();
$partial = $place();
$canceled = $place();

$key = openssl_pkey_new(['private_key_bits' => 2048]);
$request = openssl_csr_new(['commonName' => 'api-3t.sandbox.paypal.com'], $key);
openssl_x509_export(openssl_csr_sign($request, null, $key, 1), $certificate);
openssl_pkey_export($key, $privateKey);

echo json_encode([
    'wholeInvoice' => $invoice($whole, 2),
    'partialInvoice' => $invoice($partial, 1),
    'cancelInvoice' => $invoice($canceled, 2),
    'cancelOrder' => $canceled,
    'orders' => [$whole, $partial, $canceled],
    'config' => $previous,
    'certificate' => $certificate,
    'privateKey' => $privateKey,
], JSON_THROW_ON_ERROR) . "\n";
$complete = true;
