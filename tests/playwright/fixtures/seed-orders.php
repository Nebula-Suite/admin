<?php

declare(strict_types=1);

/**
 * Nebula - the orders the sales specs and the screen sweeps open.
 *
 *   php tests/playwright/fixtures/seed-orders.php      (after seed.php, which makes the product)
 *
 * Three guest orders, told apart by their email address:
 *   documents  invoiced, shipped, one of two items refunded: the document views and New Credit Memo
 *   open       nothing done with it, so it can be invoiced, shipped, held or canceled
 *   spare      invoiced, not shipped: the order sales-documents-requirejs.spec.ts ships
 *
 * Developer mode only. Restocks the product on every run, so a long-lived shop never runs out.
 * Idempotent. An order is placed again only when a run has used it up, or when newer orders have
 * pushed it out of the range the specs probe. Prints the ids the sweeps read from the environment.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;

const SKU = 'nebula-pw-product';
const SALABLE_QTY = 1000;

/** Below SALES_DOC_PROBE_LIMIT, the number of ids sales-documents-requirejs.spec.ts walks down. */
const REUSE_WITHIN = 10;

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$appState = $om->get(State::class);
$appState->setAreaCode('adminhtml');

if ($appState->getMode() !== State::MODE_DEVELOPER) {
    fwrite(STDERR, "REFUSING: this places orders and only runs in developer mode.\n");
    exit(1);
}

$om->get(\Magento\Store\Model\StoreManagerInterface::class)->setCurrentStore(1);

$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$table = static fn (string $name): string => $resource->getTableName($name);

// Unshipped orders from earlier runs keep their reservations, so these are added on top.
$reserved = (float) $db->fetchOne(
    'SELECT COALESCE(SUM(quantity), 0) FROM ' . $table('inventory_reservation') . ' WHERE sku = ?',
    [SKU]
);
$sourceItem = $om->get(\Magento\InventoryApi\Api\Data\SourceItemInterfaceFactory::class)->create();
$sourceItem->setSourceCode('default');
$sourceItem->setSku(SKU);
$sourceItem->setQuantity(SALABLE_QTY - min(0.0, $reserved));
$sourceItem->setStatus(1);
$om->get(\Magento\InventoryApi\Api\SourceItemsSaveInterface::class)->execute([$sourceItem]);

$findOrder = static function (string $email, string $condition) use ($db, $table): int {
    $newest = (int) $db->fetchOne('SELECT COALESCE(MAX(entity_id), 0) FROM ' . $table('sales_order'));

    return (int) $db->fetchOne(
        'SELECT o.entity_id FROM ' . $table('sales_order') . ' o'
        . " WHERE o.customer_email = ? AND o.state IN ('new', 'processing', 'complete')"
        . " AND o.entity_id > ? AND $condition ORDER BY o.entity_id DESC LIMIT 1",
        [$email, $newest - REUSE_WITHIN]
    );
};

$placeOrder = static function (string $email, int $qty) use ($om): int {
    $carts = $om->get(\Magento\Quote\Api\GuestCartManagementInterface::class);
    $cartId = $carts->createEmptyCart();

    $item = $om->get(\Magento\Quote\Api\Data\CartItemInterfaceFactory::class)->create();
    $item->setQuoteId($cartId)->setSku(SKU)->setQty($qty);
    $om->get(\Magento\Quote\Api\GuestCartItemRepositoryInterface::class)->save($item);

    $address = $om->get(\Magento\Quote\Api\Data\AddressInterfaceFactory::class)->create();
    $address->setFirstname('Nebula')->setLastname('Playwright')->setEmail($email)
        ->setStreet(['Teststraat 1'])->setCity('Amsterdam')->setPostcode('1011 AA')
        ->setCountryId('NL')->setTelephone('0201234567');

    $shipping = $om->get(\Magento\Checkout\Api\Data\ShippingInformationInterfaceFactory::class)->create();
    $shipping->setShippingAddress($address)->setBillingAddress($address)
        ->setShippingCarrierCode('flatrate')->setShippingMethodCode('flatrate');
    $om->get(\Magento\Checkout\Api\GuestShippingInformationManagementInterface::class)
        ->saveAddressInformation($cartId, $shipping);

    $payment = $om->get(\Magento\Quote\Api\Data\PaymentInterfaceFactory::class)->create();
    $payment->setMethod('checkmo');

    return (int) $om->get(\Magento\Checkout\Api\GuestPaymentInformationManagementInterface::class)
        ->savePaymentInformationAndPlaceOrder($cartId, $email, $payment, $address);
};

$invoice = static function (int $orderId) use ($om): void {
    $om->get(\Magento\Sales\Api\InvoiceOrderInterface::class)->execute($orderId, true);
};

$documentsEmail = 'pw-seed-documents@example.invalid';
$documents = $findOrder($documentsEmail, 'o.total_refunded > 0 AND o.total_refunded < o.total_invoiced');
if ($documents === 0) {
    $documents = $placeOrder($documentsEmail, 2);
    $invoice($documents);
    $om->get(\Magento\Sales\Api\ShipOrderInterface::class)->execute($documents);

    $refund = $om->get(\Magento\Sales\Api\Data\CreditmemoItemCreationInterfaceFactory::class)->create();
    $refund->setOrderItemId(
        (int) $db->fetchOne('SELECT MIN(item_id) FROM ' . $table('sales_order_item') . ' WHERE order_id = ?', [$documents])
    )->setQty(1);
    $om->get(\Magento\Sales\Api\RefundOrderInterface::class)->execute($documents, [$refund]);
    echo "Created documents order {$documents}\n";
}

$unshipped = 'NOT EXISTS (SELECT 1 FROM ' . $table('sales_shipment') . ' s WHERE s.order_id = o.entity_id)';
$uninvoiced = 'NOT EXISTS (SELECT 1 FROM ' . $table('sales_invoice') . ' i WHERE i.order_id = o.entity_id)';

$openEmail = 'pw-seed-open@example.invalid';
$open = $findOrder($openEmail, "$unshipped AND $uninvoiced");
if ($open === 0) {
    $open = $placeOrder($openEmail, 1);
    echo "Created open order {$open}\n";
}

$spareEmail = 'pw-seed-spare@example.invalid';
$spare = $findOrder($spareEmail, $unshipped);
if ($spare === 0) {
    $spare = $placeOrder($spareEmail, 1);
    $invoice($spare);
    echo "Created spare order {$spare}\n";
}

echo "SWEEP_ORDER_ID={$open}\n";
echo "SWEEP_CREDITMEMO_ORDER_ID={$documents}\n";
