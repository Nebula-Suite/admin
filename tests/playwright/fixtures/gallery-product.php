<?php

declare(strict_types=1);

/**
 * Nebula - a product with gallery images, for product-gallery-scope.spec.ts.
 *
 * Finds the product by its fixed SKU and gives it an image when it has none, or creates it. Prints
 * one JSON line, `{"id":N,"images":N}`, and exits non-zero when it could not produce a product with
 * at least one image, so the spec fails instead of skipping.
 *
 * Usage, from anywhere:
 *
 *   php tests/playwright/fixtures/gallery-product.php
 *
 * Idempotent: a second run finds the product and leaves it alone.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem;

$SKU = 'nebula-pw-gallery';
$NAME = 'Nebula Playwright Gallery Product';
$IMAGE = 'tmp/nebula-pw-gallery.png';

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
// Not adminhtml: Nebula_Roles' field ACL refuses every protected attribute to a script with no admin
// session. seed.php explains the choice at length.
$om->get(State::class)->setAreaCode('crontab');

$repository = $om->get(ProductRepositoryInterface::class);

try {
    $product = $repository->get($SKU, true, 0, true);
} catch (NoSuchEntityException) {
    $product = $om->get(ProductInterfaceFactory::class)->create();
    $product->setSku($SKU)
        ->setName($NAME)
        ->setAttributeSetId($product->getDefaultAttributeSetId())
        ->setStatus(Status::STATUS_ENABLED)
        ->setVisibility(Visibility::VISIBILITY_BOTH)
        ->setTypeId(Type::TYPE_SIMPLE)
        ->setPrice(9.99)
        ->setWebsiteIds([1])
        ->setStockData(['use_config_manage_stock' => 1, 'qty' => 10, 'is_in_stock' => 1]);
}

if (count($product->getMediaGalleryImages() ?? []) === 0) {
    // addImageToMediaGallery only accepts a file inside the media directory.
    $media = $om->get(Filesystem::class)->getDirectoryWrite(DirectoryList::MEDIA);
    $image = imagecreatetruecolor(320, 240);
    imagefill($image, 0, 0, imagecolorallocate($image, 99, 102, 241));
    ob_start();
    imagepng($image);
    $media->writeFile($IMAGE, (string) ob_get_clean());

    $product->addImageToMediaGallery(
        $media->getAbsolutePath($IMAGE),
        ['image', 'small_image', 'thumbnail'],
        true,
        false
    );
    $product->setStoreId(0);
    $repository->save($product);
    $product = $repository->get($SKU, false, 0, true);
}

$images = count($product->getMediaGalleryImages() ?? []);

echo json_encode(['id' => (int) $product->getId(), 'images' => $images]), "\n";

exit($images > 0 ? 0 : 1);
