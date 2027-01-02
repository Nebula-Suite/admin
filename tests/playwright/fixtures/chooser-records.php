<?php
/**
 * Nebula - a CMS block, a product and a category for the widget choosers to list.
 *
 * Usage: php tests/playwright/fixtures/chooser-records.php setup | teardown
 */

declare(strict_types=1);

require (require __DIR__ . '/magento-root.php');

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\CategoryInterfaceFactory;
use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\Data\BlockInterfaceFactory;
use Magento\Cms\Model\ResourceModel\Block\CollectionFactory as BlockCollectionFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;
use Magento\Store\Model\StoreManagerInterface;

const IDENTIFIER = 'nebula-pw-chooser';
const NAME = 'Nebula Playwright Chooser';

$mode = (string) ($argv[1] ?? '');
if (!in_array($mode, ['setup', 'teardown'], true)) {
    fwrite(STDERR, "usage: chooser-records.php setup|teardown\n");
    exit(2);
}

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('crontab');
$om->get(Registry::class)->register('isSecureArea', true);
$blocks = $om->get(BlockRepositoryInterface::class);
$products = $om->get(ProductRepositoryInterface::class);
$categories = $om->get(CategoryRepositoryInterface::class);

// Setup starts with the same removal, so an interrupted run leaves nothing to trip over.
foreach ($om->get(BlockCollectionFactory::class)->create()->addFieldToFilter('identifier', IDENTIFIER) as $block) {
    $blocks->delete($block);
}
foreach ($om->get(CategoryCollectionFactory::class)->create()->addAttributeToFilter('name', NAME) as $category) {
    $categories->delete($category);
}
try {
    $products->delete($products->get(IDENTIFIER, true, 0, true));
} catch (NoSuchEntityException) {
    // Nothing to remove.
}

if ($mode === 'teardown') {
    exit(0);
}

$block = $om->get(BlockInterfaceFactory::class)->create();
$block->setIdentifier(IDENTIFIER)->setTitle(NAME)->setContent('<p>Chooser</p>')->setIsActive(true);
$block->setData('stores', [0]);
$blocks->save($block);

$product = $om->get(ProductInterfaceFactory::class)->create();
$product->setSku(IDENTIFIER)
    ->setName(NAME)
    ->setAttributeSetId($product->getDefaultAttributeSetId())
    ->setTypeId(Type::TYPE_SIMPLE)
    ->setPrice(9.99)
    ->setWebsiteIds([1])
    ->setStoreId(0)
    // The name alone would give it the category's URL.
    ->setUrlKey(IDENTIFIER . '-product');
$products->save($product);

$category = $om->get(CategoryInterfaceFactory::class)->create();
$category->setName(NAME)
    ->setIsActive(true)
    ->setParentId((int) $om->get(StoreManagerInterface::class)->getDefaultStoreView()->getRootCategoryId());
$categories->save($category);
