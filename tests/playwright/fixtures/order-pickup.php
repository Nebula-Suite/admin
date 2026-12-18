<?php

declare(strict_types=1);

/**
 * Nebula - a store pickup order, for sales-pickup-notify.spec.ts.
 *
 * Usage, from anywhere:
 *
 *   php tests/playwright/fixtures/order-pickup.php setup                (prints JSON)
 *   php tests/playwright/fixtures/order-pickup.php teardown '<that JSON>'
 *
 * setup marks the first order that is open and unshipped as a pickup order (a row in
 * inventory_pickup_location_order) and prints the order id with everything the notify action is
 * about to change: order state, item shipped quantities, source stock, reservations, status
 * history and shipments. teardown puts all of it back, so the install is as it was.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;

[, $mode, $snapshotJson] = $argv + [null, '', ''];
if (!in_array($mode, ['setup', 'teardown'], true)) {
    fwrite(STDERR, "usage: order-pickup.php setup | teardown '<json>'\n");
    exit(2);
}

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('crontab');

$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$table = static fn (string $name): string => $resource->getTableName($name);

if ($mode === 'setup') {
    $order = $db->fetchRow(
        'SELECT o.entity_id, o.state, o.status FROM ' . $table('sales_order') . ' o'
        . " WHERE o.state IN ('new', 'processing')"
        . ' AND NOT EXISTS (SELECT 1 FROM ' . $table('sales_shipment') . ' s WHERE s.order_id = o.entity_id)'
        . ' ORDER BY o.entity_id LIMIT 1'
    );
    if (!$order) {
        fwrite(STDERR, "The install has no open order without a shipment.\n");
        exit(1);
    }
    $orderId = (int) $order['entity_id'];

    $snapshot = [
        'orderId' => $orderId,
        'state' => $order['state'],
        'status' => $order['status'],
        'items' => $db->fetchPairs(
            'SELECT item_id, qty_shipped FROM ' . $table('sales_order_item') . ' WHERE order_id = ?',
            [$orderId]
        ),
        'stock' => $db->fetchAll(
            'SELECT source_code, sku, quantity, status FROM ' . $table('inventory_source_item')
            . ' WHERE sku IN (SELECT sku FROM ' . $table('sales_order_item') . ' WHERE order_id = ?)',
            [$orderId]
        ),
        'maxReservation' => (int) $db->fetchOne('SELECT COALESCE(MAX(reservation_id), 0) FROM ' . $table('inventory_reservation')),
        'maxHistory' => (int) $db->fetchOne('SELECT COALESCE(MAX(entity_id), 0) FROM ' . $table('sales_order_status_history')),
    ];

    $db->insert($table('inventory_pickup_location_order'), ['order_id' => $orderId, 'pickup_location_code' => 'default']);

    echo json_encode($snapshot) . "\n";
    exit(0);
}

/** @var array<string, mixed> $snapshot */
$snapshot = json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR);
$orderId = (int) $snapshot['orderId'];

$db->delete($table('inventory_pickup_location_order'), ['order_id = ?' => $orderId]);

foreach ($db->fetchCol('SELECT entity_id FROM ' . $table('sales_shipment') . ' WHERE order_id = ?', [$orderId]) as $shipmentId) {
    $db->delete($table('sales_shipment'), ['entity_id = ?' => $shipmentId]);
}
$db->delete($table('sales_shipment_grid'), ['order_id = ?' => $orderId]);

foreach ($snapshot['items'] as $itemId => $shipped) {
    $db->update($table('sales_order_item'), ['qty_shipped' => $shipped], ['item_id = ?' => (int) $itemId]);
}
foreach ($snapshot['stock'] as $row) {
    $db->update(
        $table('inventory_source_item'),
        ['quantity' => $row['quantity'], 'status' => $row['status']],
        ['source_code = ?' => $row['source_code'], 'sku = ?' => $row['sku']]
    );
}
$db->delete($table('inventory_reservation'), ['reservation_id > ?' => (int) $snapshot['maxReservation']]);
$db->delete($table('sales_order_status_history'), ['entity_id > ?' => (int) $snapshot['maxHistory']]);

$db->update($table('sales_order'), ['state' => $snapshot['state'], 'status' => $snapshot['status']], ['entity_id = ?' => $orderId]);
$db->update($table('sales_order_grid'), ['status' => $snapshot['status']], ['entity_id = ?' => $orderId]);
