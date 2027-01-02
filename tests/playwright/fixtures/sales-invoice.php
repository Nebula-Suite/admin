<?php

declare(strict_types=1);

/**
 * Nebula - the invoices behind sales-invoice-actions.spec.ts.
 *
 *   php tests/playwright/fixtures/sales-invoice.php setup <gateway port>      (prints JSON)
 *   php tests/playwright/fixtures/sales-invoice.php teardown '<that JSON>'
 *
 * setup places six orders authorised with PayPal Express: three with an invoice that is not captured,
 * one without an invoice and two that Payflow Pro holds for review. It also makes a customer with a
 * billing agreement, sends PayPal's calls to the spec's stand-in gateway on a local port, and prints a
 * certificate for that gateway. teardown restores the settings and removes the orders, the product, the
 * customer and the agreement. A setup that fails restores the settings itself.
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
    'payment/paypal_billing_agreement/verify_peer' => '0',
    'paypal/wpp/sandbox_flag' => '1',
    'paypal/wpp/use_proxy' => '1',
    'paypal/wpp/proxy_host' => '127.0.0.1',
];
const PORT_PATH = 'paypal/wpp/proxy_port';
/** Payflow Pro ignores its proxy settings in Magento 2.4.9, so its address itself points at the gateway. */
const PAYFLOW_URL_PATHS = [
    'payment/payflowpro/transaction_url',
    'payment/payflowpro/transaction_url_test_mode',
];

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
$paths = [...array_keys(SETTINGS), PORT_PATH, ...PAYFLOW_URL_PATHS];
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
    // Takes the agreement along: its customer_id is a cascading foreign key.
    $om->get(\Magento\Customer\Api\CustomerRepositoryInterface::class)->deleteById((int) $snapshot['customer']);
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
$port = (int) $argument;
$settings = SETTINGS + [PORT_PATH => (string) $port]
    + array_fill_keys(PAYFLOW_URL_PATHS, "http://127.0.0.1:$port/");
foreach ($settings as $path => $value) {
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

/**
 * Puts an order where its payment is held for review and returns the order id.
 *
 * With Payflow Pro, because Magento 2.4.9 cannot settle a review through PayPal Express: that takes
 * three gateway calls in one request and the second always fails on a connection without an address.
 */
$hold = static function (int $orderId) use ($db, $table): int {
    $db->update(
        $table('sales_order_payment'),
        ['method' => 'payflowpro', 'cc_exp_month' => '12', 'cc_exp_year' => (string) ((int) date('Y') + 2)],
        ['parent_id = ?' => $orderId]
    );
    $db->update(
        $table('sales_order'),
        ['state' => 'payment_review', 'status' => 'payment_review'],
        ['entity_id = ?' => $orderId]
    );
    $db->update($table('sales_order_grid'), ['status' => 'payment_review'], ['entity_id = ?' => $orderId]);

    return $orderId;
};

$whole = $place();
$partial = $place();
$canceled = $place();
$void = $place();
$accept = $hold($place());
$deny = $hold($place());

$customer = $om->create(\Magento\Customer\Model\Customer::class);
$customer->setWebsiteId((int) $store->getWebsiteId())->setStoreId((int) $store->getId())
    ->setFirstname('Nebula')->setLastname('Agreement')
    ->setEmail('pw-agreement-' . bin2hex(random_bytes(4)) . '@example.invalid')->save();
$agreement = $om->create(\Magento\Paypal\Model\Billing\Agreement::class);
$agreement->addData([
    'customer_id' => (int) $customer->getId(),
    'method_code' => 'paypal_billing_agreement',
    'reference_id' => 'B-PW' . strtoupper(bin2hex(random_bytes(6))),
    'status' => 'active',
    'store_id' => (int) $store->getId(),
])->setStoreId((int) $store->getId());
$agreement->getResource()->save($agreement);

$key = openssl_pkey_new(['private_key_bits' => 2048]);
$request = openssl_csr_new(['commonName' => 'api-3t.sandbox.paypal.com'], $key);
openssl_x509_export(openssl_csr_sign($request, null, $key, 1), $certificate);
openssl_pkey_export($key, $privateKey);

echo json_encode([
    'wholeInvoice' => $invoice($whole, 2),
    'partialInvoice' => $invoice($partial, 1),
    'cancelInvoice' => $invoice($canceled, 2),
    'cancelOrder' => $canceled,
    'voidOrder' => $void,
    'acceptOrder' => $accept,
    'denyOrder' => $deny,
    'agreement' => (int) $agreement->getId(),
    'agreementReference' => $agreement->getReferenceId(),
    'customer' => (int) $customer->getId(),
    'orders' => [$whole, $partial, $canceled, $void, $accept, $deny],
    'config' => $previous,
    'certificate' => $certificate,
    'privateKey' => $privateKey,
], JSON_THROW_ON_ERROR) . "\n";
$complete = true;
