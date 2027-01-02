<?php

declare(strict_types=1);

/**
 * Nebula - the review and rating that review-store-views.spec.ts works on.
 *
 *   php tests/playwright/fixtures/review-store-views.php seed <name>      (prints the review id and its store views as JSON)
 *   php tests/playwright/fixtures/review-store-views.php review <name>    (prints the review's store ids as JSON)
 *   php tests/playwright/fixtures/review-store-views.php rating <name>    (prints the rating's id and store ids as JSON, null when absent)
 *   php tests/playwright/fixtures/review-store-views.php teardown <name>
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Registry;
use Magento\Review\Model\Rating;
use Magento\Review\Model\Review;
use Magento\Store\Model\StoreManagerInterface;

[, $mode, $name] = $argv + [null, '', ''];
if (!in_array($mode, ['seed', 'review', 'rating', 'teardown'], true) || $name === '') {
    fwrite(STDERR, "usage: review-store-views.php seed|review|rating|teardown <name>\n");
    exit(2);
}

$objectManager = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$resource = $objectManager->get(ResourceConnection::class);
$db = $resource->getConnection();
$table = static fn (string $name): string => $resource->getTableName($name);
$ints = static fn (array $ids): array => array_map('intval', $ids);

$reviewId = (int) $db->fetchOne(
    $db->select()->from($table('review_detail'), ['review_id'])->where('title = ?', $name)
);
$ratingId = (int) $db->fetchOne(
    $db->select()->from($table('rating'), ['rating_id'])->where('rating_code = ?', $name)
);

if ($mode === 'seed') {
    $views = array_slice(array_keys($objectManager->get(StoreManagerInterface::class)->getStores()), 0, 2);
    $productId = (int) $db->fetchOne(
        $db->select()->from($table('catalog_product_entity'), ['entity_id'])->order('entity_id')->limit(1)
    );
    if (count($views) < 2 || $productId === 0) {
        fwrite(STDERR, "needs a product and two store views\n");
        exit(1);
    }
    $review = $objectManager->create(Review::class);
    $review->setEntityId($review->getEntityIdByCode(Review::ENTITY_PRODUCT_CODE))
        ->setEntityPkValue($productId)
        ->setStatusId(Review::STATUS_APPROVED)
        ->setStoreId($views[0])
        ->setStores($views)
        ->setNickname('Lane')
        ->setTitle($name)
        ->setDetail('Saved by a click test.')
        ->save();
    echo json_encode(['id' => (int) $review->getId(), 'views' => $ints($views)]);
}

if ($mode === 'review') {
    echo json_encode($ints($db->fetchCol(
        $db->select()->from($table('review_store'), ['store_id'])->where('review_id = ?', $reviewId)->order('store_id')
    )));
}

if ($mode === 'rating') {
    echo json_encode($ratingId === 0 ? null : ['id' => $ratingId, 'stores' => $ints($db->fetchCol(
        $db->select()->from($table('rating_store'), ['store_id'])->where('rating_id = ?', $ratingId)->order('store_id')
    ))]);
}

if ($mode === 'teardown') {
    // Core refuses model deletes outside a secure area.
    $objectManager->get(Registry::class)->register('isSecureArea', true);
    if ($reviewId !== 0) {
        $objectManager->create(Review::class)->load($reviewId)->delete();
    }
    if ($ratingId !== 0) {
        $objectManager->create(Rating::class)->load($ratingId)->delete();
    }
}
