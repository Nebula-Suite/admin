<?php

declare(strict_types=1);

/**
 * Nebula - reads and removes the order comments sales-order-comment.spec.ts writes.
 *
 *   php fixtures/order-comments.php read <marker>    (prints JSON rows)
 *   php fixtures/order-comments.php remove <marker>
 *   php fixtures/order-comments.php add-status <marker>
 *
 * add-status gives the state of a new order a second status named after the marker, which remove deletes.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;

[, $mode, $marker] = $argv + [null, '', ''];
if (!in_array($mode, ['read', 'remove', 'add-status'], true) || !str_starts_with($marker, 'pw-comment-')) {
    fwrite(STDERR, "usage: order-comments.php read|remove|add-status pw-comment-<id>\n");
    exit(2);
}

$resource = Bootstrap::create(BP, $_SERVER)->getObjectManager()->get(ResourceConnection::class);
$db = $resource->getConnection();
$table = $resource->getTableName('sales_order_status_history');
$where = ['comment LIKE ?' => $marker . '%'];

$statusTable = $resource->getTableName('sales_order_status');
$stateTable = $resource->getTableName('sales_order_status_state');

if ($mode === 'add-status') {
    $db->insert($statusTable, ['status' => $marker, 'label' => $marker]);
    $db->insert($stateTable, ['status' => $marker, 'state' => 'new', 'is_default' => 0, 'visible_on_front' => 0]);
    echo "added\n";
    exit(0);
}

if ($mode === 'remove') {
    $db->delete($table, $where);
    // The order-acl teardown restores the order row, so no order keeps the status.
    $db->delete($stateTable, ['status = ?' => $marker]);
    $db->delete($statusTable, ['status = ?' => $marker]);
    echo "removed\n";
    exit(0);
}

$select = $db->select()
    ->from($table, ['comment', 'is_customer_notified', 'is_visible_on_front'])
    ->where('comment LIKE ?', $marker . '%')
    ->order('entity_id');
echo json_encode($db->fetchAll($select), JSON_THROW_ON_ERROR) . "\n";
