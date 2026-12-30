<?php
/**
 * Nebula - Playwright fixture for a product whose description holds a list.
 *
 * Usage (from the Magento install root): php list-product.php create <html> | read | delete
 * "create" prints the product id, "read" prints the stored description.
 */

declare(strict_types=1);

require (require __DIR__ . '/magento-root.php');

use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Type;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;

$SKU = 'nebula-pw-lists';
$action = (string) ($argv[1] ?? '');

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('crontab');
$om->get(Registry::class)->register('isSecureArea', true);
$repository = $om->get(ProductRepositoryInterface::class);

try {
    $product = $repository->get($SKU, true, 0, true);
} catch (NoSuchEntityException) {
    $product = null;
}

if ($action === 'read') {
    echo $product?->getData('description'), "\n";
    exit(0);
}

if ($product) {
    $repository->delete($product);
}

if ($action === 'create') {
    $product = $om->get(ProductInterfaceFactory::class)->create();
    $product->setSku($SKU)
        ->setName('Nebula Playwright List Product')
        ->setAttributeSetId($product->getDefaultAttributeSetId())
        ->setTypeId(Type::TYPE_SIMPLE)
        ->setPrice(9.99)
        ->setWebsiteIds([1])
        ->setStoreId(0)
        ->setData('description', (string) ($argv[2] ?? ''));
    echo $repository->save($product)->getId(), "\n";
}
