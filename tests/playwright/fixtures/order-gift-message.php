<?php

declare(strict_types=1);

/**
 * Nebula - an order that may carry a gift message, for sales-conditional-rows.spec.ts.
 *
 * Usage, from anywhere:
 *
 *   php tests/playwright/fixtures/order-gift-message.php setup      (prints JSON)
 *   php tests/playwright/fixtures/order-gift-message.php teardown <order_id> <previous>
 *
 * setup switches on gift messages for whole orders (sales/gift_options/allow_order), as it is off
 * on a fresh install, and prints the first order without a gift message together with the value it replaced. teardown puts
 * that value back (`-` when the setting had no row of its own) and removes any gift message the
 * order picked up, so the install is as it was.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;

const PATH_ALLOW_ORDER = 'sales/gift_options/allow_order';

[, $mode] = $argv + [null, ''];
if (!in_array($mode, ['setup', 'teardown'], true)) {
    fwrite(STDERR, "usage: order-gift-message.php setup | teardown <order_id> <previous>\n");
    exit(2);
}

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('crontab');

$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$writer = $om->get(WriterInterface::class);
$config = $om->get(ReinitableConfigInterface::class);

if ($mode === 'setup') {
    $orderId = (int) $db->fetchOne('SELECT MIN(entity_id) FROM ' . $resource->getTableName('sales_order') . ' WHERE gift_message_id IS NULL');
    if ($orderId === 0) {
        fwrite(STDERR, "The install has no order to put a gift message on.\n");
        exit(1);
    }

    $previous = $db->fetchOne(
        'SELECT value FROM ' . $resource->getTableName('core_config_data')
        . " WHERE path = ? AND scope = 'default' AND scope_id = 0",
        [PATH_ALLOW_ORDER]
    );
    $writer->save(PATH_ALLOW_ORDER, '1');
    $config->reinit();

    echo json_encode(['orderId' => $orderId, 'previous' => $previous === false ? '-' : (string) $previous]) . "\n";
    exit(0);
}

$orderId = (int) ($argv[2] ?? 0);
$previous = (string) ($argv[3] ?? '-');

if ($previous === '-') {
    $writer->delete(PATH_ALLOW_ORDER);
} else {
    $writer->save(PATH_ALLOW_ORDER, $previous);
}

$messageId = (int) $db->fetchOne(
    'SELECT gift_message_id FROM ' . $resource->getTableName('sales_order') . ' WHERE entity_id = ?',
    [$orderId]
);
if ($messageId > 0) {
    $db->update($resource->getTableName('sales_order'), ['gift_message_id' => null], ['entity_id = ?' => $orderId]);
    $db->delete($resource->getTableName('gift_message'), ['gift_message_id = ?' => $messageId]);
}
$config->reinit();
