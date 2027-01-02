<?php

declare(strict_types=1);

/**
 * Nebula - the orders sales-document-create.spec.ts works on.
 *
 * Usage, from anywhere:
 *
 *   php tests/playwright/fixtures/sales-documents.php setup                 (prints the order id)
 *   php tests/playwright/fixtures/sales-documents.php shipment <order id>   (prints the shipment id)
 *   php tests/playwright/fixtures/sales-documents.php teardown <order id> [<order id> ...]
 *
 * setup places a check / money order for two pieces of a product of its own. teardown removes the
 * orders with their documents, and the product, so name every order of the run.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;

const SKU = 'nebula-pw-documents';

[, $mode, $argument] = $argv + [null, '', ''];
if ($mode !== 'setup' && (!in_array($mode, ['shipment', 'teardown'], true) || (int) $argument < 1)) {
    fwrite(STDERR, "usage: sales-documents.php setup | shipment <order id> | teardown <order id> [<order id> ...]\n");
    exit(2);
}

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');
$products = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);

$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$orderId = (int) $argument;

if ($mode === 'shipment') {
    echo $db->fetchOne(
        'SELECT entity_id FROM ' . $resource->getTableName('sales_shipment') . ' WHERE order_id = ?',
        [$orderId]
    ) . "\n";
    exit(0);
}

if ($mode === 'teardown') {
    $orderIds = array_map('intval', array_slice($argv, 2));
    foreach (['sales_invoice_grid', 'sales_creditmemo_grid', 'sales_shipment_grid'] as $grid) {
        $db->delete($resource->getTableName($grid), ['order_id IN (?)' => $orderIds]);
    }
    $db->delete($resource->getTableName('sales_order_grid'), ['entity_id IN (?)' => $orderIds]);
    $db->delete($resource->getTableName('sales_order'), ['entity_id IN (?)' => $orderIds]);
    $db->delete($resource->getTableName('inventory_reservation'), ['sku = ?' => SKU]);
    $om->get(\Magento\Framework\Registry::class)->register('isSecureArea', true);
    $products->deleteById(SKU);
    echo "removed\n";
    exit(0);
}

$stores = $om->get(\Magento\Store\Model\StoreManagerInterface::class);
$store = $stores->getStore('default');
$stores->setCurrentStore($store->getId());

$product = $om->create(\Magento\Catalog\Model\Product::class);
if (!$product->getIdBySku(SKU)) {
    $product->setTypeId('simple')->setAttributeSetId($product->getDefaultAttributeSetId())
        ->setWebsiteIds([(int) $store->getWebsiteId()])->setName('Nebula Playwright Documents')->setSku(SKU)
        ->setPrice(10)->setWeight(1)->setStatus(1)->setVisibility(4)
        ->setStockData(['qty' => 100, 'is_in_stock' => 1]);
    $products->save($product);
    foreach (['cataloginventory_stock', 'inventory', 'catalog_product_price'] as $indexer) {
        $om->get(\Magento\Framework\Indexer\IndexerRegistry::class)->get($indexer)->reindexAll();
    }
}

$email = 'pw-documents-' . bin2hex(random_bytes(4)) . '@example.invalid';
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

echo $om->create(\Magento\Quote\Api\CartManagementInterface::class)->submit($quote)->getId() . "\n";
