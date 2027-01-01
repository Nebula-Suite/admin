<?php

declare(strict_types=1);

/**
 * Nebula - reads back and removes the review that review-new.spec.ts saves.
 *
 *   php tests/playwright/fixtures/review-row.php find <title>      (prints JSON, null when absent)
 *   php tests/playwright/fixtures/review-row.php teardown <title>
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Registry;
use Magento\Review\Model\Review;

[, $mode, $title] = $argv + [null, '', ''];
if (!in_array($mode, ['find', 'teardown'], true) || $title === '') {
    fwrite(STDERR, "usage: review-row.php find|teardown <title>\n");
    exit(2);
}

$objectManager = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$resource = $objectManager->get(ResourceConnection::class);
$db = $resource->getConnection();
$table = static fn (string $name): string => $resource->getTableName($name);

$row = $db->fetchRow(
    $db->select()
        ->from(['d' => $table('review_detail')], ['review_id', 'nickname', 'detail'])
        ->join(['r' => $table('review')], 'r.review_id = d.review_id', ['status_id'])
        ->join(['p' => $table('catalog_product_entity')], 'p.entity_id = r.entity_pk_value', ['sku'])
        ->where('d.title = ?', $title)
);

if ($mode === 'teardown') {
    if ($row) {
        // Core refuses model deletes outside a secure area.
        $objectManager->get(Registry::class)->register('isSecureArea', true);
        // Deleting through the model recounts the product's review summary.
        $objectManager->create(Review::class)->load($row['review_id'])->delete();
    }
    exit(0);
}

if ($row) {
    $row['votes'] = $db->fetchCol(
        $db->select()->from($table('rating_option_vote'), ['value'])->where('review_id = ?', $row['review_id'])
    );
}

echo json_encode($row ?: null);
