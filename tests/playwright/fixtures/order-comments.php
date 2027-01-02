<?php

declare(strict_types=1);

/**
 * Nebula - reads and removes the order comments sales-order-comment.spec.ts writes.
 *
 *   php fixtures/order-comments.php read <marker>    (prints JSON rows)
 *   php fixtures/order-comments.php remove <marker>
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;

[, $mode, $marker] = $argv + [null, '', ''];
if (!in_array($mode, ['read', 'remove'], true) || !str_starts_with($marker, 'pw-comment-')) {
    fwrite(STDERR, "usage: order-comments.php read|remove pw-comment-<id>\n");
    exit(2);
}

$resource = Bootstrap::create(BP, $_SERVER)->getObjectManager()->get(ResourceConnection::class);
$db = $resource->getConnection();
$table = $resource->getTableName('sales_order_status_history');
$where = ['comment LIKE ?' => $marker . '%'];

if ($mode === 'remove') {
    $db->delete($table, $where);
    echo "removed\n";
    exit(0);
}

$select = $db->select()
    ->from($table, ['comment', 'is_customer_notified', 'is_visible_on_front'])
    ->where('comment LIKE ?', $marker . '%')
    ->order('entity_id');
echo json_encode($db->fetchAll($select), JSON_THROW_ON_ERROR) . "\n";
