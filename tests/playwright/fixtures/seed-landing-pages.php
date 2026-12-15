<?php
/**
 * Nebula - Playwright fixture seed for the Pro landing page step of the CI job.
 *
 * Needs nebula/module-landing-page-pro installed. Creates three in-stock simple products and two
 * active landing pages in store 1 that both pin all three, then runs the Pro indexer, so the
 * attribution spec has a page with something to buy and that page has a related page to render.
 * Prints LP_ATTRIBUTION_PAGE and LP_ATTRIBUTION_PAGE_ID for the job.
 *
 * Usage (from the Magento install root): php tests/playwright/fixtures/seed-landing-pages.php
 *
 * Idempotent, although the job restores the database after the step anyway.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
// Not adminhtml: the Nebula_Roles field ACL refuses a price write from a script with no admin session.
$om->get(\Magento\Framework\App\State::class)->setAreaCode('crontab');

$STORE_ID = 1;
$SKUS = ['nebula-pw-lp-1', 'nebula-pw-lp-2', 'nebula-pw-lp-3'];
$PAGES = [
    'bags-for-the-gym' => 'Bags for the gym',
    'ci-related-gym-gear' => 'Gym gear',
];

$productRepository = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
foreach ($SKUS as $i => $sku) {
    try {
        $productRepository->get($sku, false, 0, true);
    } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
        $product = $om->get(\Magento\Catalog\Api\Data\ProductInterfaceFactory::class)->create();
        $product->setSku($sku)
            ->setName('Nebula Playwright Gym Bag ' . ($i + 1))
            ->setUrlKey($sku)
            ->setAttributeSetId(4)
            ->setStatus(\Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED)
            ->setVisibility(\Magento\Catalog\Model\Product\Visibility::VISIBILITY_BOTH)
            ->setTypeId(\Magento\Catalog\Model\Product\Type::TYPE_SIMPLE)
            ->setPrice(25 + $i)
            ->setWeight(1)
            ->setWebsiteIds([1])
            ->setStockData(['use_config_manage_stock' => 1, 'manage_stock' => 1, 'is_in_stock' => 1, 'qty' => 1000]);
        $productRepository->save($product);
        echo "Created product: sku={$sku}\n";
    }
}

// Outside adminhtml no observer turns the legacy stock data into an MSI source item, so the product
// would show without an add-to-cart form.
$sourceItems = [];
foreach ($SKUS as $sku) {
    $sourceItem = $om->get(\Magento\InventoryApi\Api\Data\SourceItemInterfaceFactory::class)->create();
    $sourceItem->setSku($sku);
    $sourceItem->setSourceCode('default');
    $sourceItem->setQuantity(1000);
    $sourceItem->setStatus(\Magento\InventoryApi\Api\Data\SourceItemInterface::STATUS_IN_STOCK);
    $sourceItems[] = $sourceItem;
}
$om->get(\Magento\InventoryApi\Api\SourceItemsSaveInterface::class)->execute($sourceItems);
foreach (['cataloginventory_stock', 'inventory', 'catalog_product_price', 'catalogsearch_fulltext'] as $indexerId) {
    $om->get(\Magento\Framework\Indexer\IndexerRegistry::class)->get($indexerId)->reindexAll();
}

$isSalable = $om->get(\Magento\InventorySalesApi\Api\IsProductSalableInterface::class);
$stockId = (int) $om->get(\Magento\InventorySalesApi\Api\StockResolverInterface::class)
    ->execute(\Magento\InventorySalesApi\Api\Data\SalesChannelInterface::TYPE_WEBSITE, 'base')
    ->getStockId();
foreach ($SKUS as $sku) {
    if (!$isSalable->execute($sku, $stockId)) {
        fwrite(STDERR, "{$sku} is not salable on stock {$stockId}\n");
        exit(1);
    }
}

$pageRepository = $om->get(\Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface::class);
$pageFactory = $om->get(\Nebula\LandingPage\Api\V1\Data\LandingPageInterfaceFactory::class);
$resource = $om->get(\Magento\Framework\App\ResourceConnection::class);
$connection = $resource->getConnection();
$pageTable = $resource->getTableName('nebula_landing_page');

$pageIds = [];
foreach ($PAGES as $urlKey => $title) {
    $pageId = (int) $connection->fetchOne(
        $connection->select()->from($pageTable, 'page_id')->where('url_key = ?', $urlKey)
    );
    $page = $pageId > 0 ? $pageRepository->getById($pageId) : $pageFactory->create();
    $page->setData(LandingPageInterface::TITLE, $title)
        ->setData(LandingPageInterface::URL_KEY, $urlKey)
        ->setData(LandingPageInterface::IS_ACTIVE, 1)
        ->setData(LandingPageInterface::DISPLAY_MODE, LandingPageInterface::DISPLAY_MODE_BOTH)
        ->setData(LandingPageInterface::SKU_LIST, implode("\n", $SKUS))
        ->setData(LandingPageInterface::ROBOTS, 'INDEX,FOLLOW')
        ->setData(LandingPageInterface::STORE_IDS, [$STORE_ID]);
    $page = $pageRepository->save($page);
    $pageIds[$urlKey] = (int) $page->getId();
    echo "Saved landing page: {$urlKey} id={$pageIds[$urlKey]}\n";

    // No conditions, only pins: the indexer then returns exactly these products for the page.
    $connection->insertOnDuplicate(
        $resource->getTableName('nebula_landing_page_rule'),
        ['page_id' => $pageIds[$urlKey], 'conditions' => '', 'pinned_skus' => implode("\n", $SKUS), 'min_products' => 0],
        ['conditions', 'pinned_skus', 'min_products']
    );
}

$om->get(\Magento\Framework\Indexer\IndexerRegistry::class)->get('nebula_landing_page')->reindexAll();

$indexed = (int) $connection->fetchOne(
    $connection->select()
        ->from($resource->getTableName('nebula_landing_page_index'), 'COUNT(*)')
        ->where('page_id = ?', $pageIds['bags-for-the-gym'])
        ->where('store_id = ?', $STORE_ID)
);
if ($indexed < count($SKUS)) {
    fwrite(STDERR, "The Pro indexer put {$indexed} products on bags-for-the-gym, expected " . count($SKUS) . "\n");
    exit(1);
}

echo "LP_ATTRIBUTION_PAGE=bags-for-the-gym\n";
echo 'LP_ATTRIBUTION_PAGE_ID=' . $pageIds['bags-for-the-gym'] . "\n";
