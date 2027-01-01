<?php

declare(strict_types=1);

/**
 * Nebula - the shipping and payment method order-create-toolbar.spec.ts places an order with.
 *
 * Usage, from anywhere:
 *
 *   php tests/playwright/fixtures/order-place.php setup                          (prints JSON)
 *   php tests/playwright/fixtures/order-place.php teardown <previous> [order_id]
 *
 * setup switches on flat rate and check / money order and prints the values it replaced. teardown
 * puts them back and cancels the placed order, so its stock reservation is released.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;

const PATHS = ['carriers/flatrate/active', 'payment/checkmo/active'];

[, $mode] = $argv + [null, ''];
if (!in_array($mode, ['setup', 'teardown'], true)) {
    fwrite(STDERR, "usage: order-place.php setup | teardown <previous> [order_id]\n");
    exit(2);
}

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');

$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$writer = $om->get(WriterInterface::class);
$config = $om->get(ReinitableConfigInterface::class);

if ($mode === 'setup') {
    $previous = [];
    foreach (PATHS as $path) {
        $value = $db->fetchOne(
            'SELECT value FROM ' . $resource->getTableName('core_config_data')
            . " WHERE path = ? AND scope = 'default' AND scope_id = 0",
            [$path]
        );
        $previous[$path] = $value === false ? null : (string) $value;
        $writer->save($path, '1');
    }
    $config->reinit();

    echo json_encode(['previous' => base64_encode((string) json_encode($previous))]) . "\n";
    exit(0);
}

foreach (json_decode((string) base64_decode($argv[2] ?? ''), true) ?: [] as $path => $value) {
    $value === null ? $writer->delete($path) : $writer->save($path, $value);
}
$config->reinit();

$orderId = (int) ($argv[3] ?? 0);
if ($orderId > 0) {
    $om->get(\Magento\Sales\Api\OrderManagementInterface::class)->cancel($orderId);
}
