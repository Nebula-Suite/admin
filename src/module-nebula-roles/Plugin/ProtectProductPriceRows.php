<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Bundle\Model\Product\Price as BundlePrice;
use Magento\Bundle\Model\Product\Type as BundleType;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\PriceRows;

/**
 * Asks for the price permission on the prices that are rows of their own rather than product attributes:
 * tier prices, custom option prices and bundle item prices. Values sent back unchanged are accepted.
 */
class ProtectProductPriceRows
{
    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly UserContextInterface $userContext,
        private readonly StoreManagerInterface $storeManager,
        private readonly RequestInterface $request,
        private readonly PriceRows $priceRows
    ) {
    }

    /**
     * A product form saves the store view it was opened on. Checked before core builds the product, which
     * for a configurable already saves the variations.
     *
     * @param Helper $subject
     * @param Product $product
     * @return null
     * @throws AuthorizationException
     */
    public function beforeInitialize(Helper $subject, Product $product): ?array
    {
        $posted = $this->request->getPost('product')['store_id'] ?? null;

        if ($posted !== null && $this->isRestricted()) {
            $opened = (int) $this->request->getParam('store', 0);

            if ((int) $this->storeManager->getStore($posted)->getId() !== $opened) {
                $this->refuse('store_id');
            }
        }

        return null;
    }

    /**
     * The admin form. Has to run after the bundle module put the posted items on the product.
     *
     * @throws AuthorizationException
     */
    public function afterInitialize(Helper $subject, Product $result): Product
    {
        if ($this->isRestricted()) {
            $this->assertUnchanged($result, (bool) $result->getCanSaveCustomOptions());
        }

        return $result;
    }

    /**
     * REST and any other repository caller.
     *
     * @throws AuthorizationException
     */
    public function beforeSave(
        ProductRepositoryInterface $subject,
        ProductInterface $product,
        mixed $saveOptions = null
    ): array {
        if ($this->isRestricted()) {
            $this->assertUnchanged($product, $product instanceof Product && $product->hasData('options'));
        }

        return [$product, $saveOptions];
    }

    private function isRestricted(): bool
    {
        return (bool) $this->userContext->getUserId() && !$this->guard->isEditable('price');
    }

    private function assertUnchanged(ProductInterface $product, bool $savesOptions): void
    {
        if (!$product instanceof Product) {
            return;
        }

        $stored = $this->storedProduct($product);

        $tierPrices = $product->getData('tier_price');
        if (
            is_array($tierPrices) && !$this->priceRows->same(
                $this->priceRows->tierPrices($tierPrices),
                $this->priceRows->tierPrices((array) $stored?->getData('tier_price'))
            )
        ) {
            $this->refuse('tier_price');
        }

        if (
            $savesOptions && !$this->priceRows->same(
                $this->priceRows->customOptions((array) $product->getOptions()),
                $this->priceRows->customOptions((array) $stored?->getOptions())
            )
        ) {
            $this->refuse('options');
        }

        $this->assertBundleUnchanged($product, $stored);
    }

    private function assertBundleUnchanged(Product $product, ?Product $stored): void
    {
        $options = $this->bundleOptions($product);

        // The same condition core's save handler writes the items under.
        if (
            ($product->getData('type_id') ?? $stored?->getTypeId()) !== BundleType::TYPE_CODE
            || ($options === null || $options === []) && !$product->getDropOptions()
        ) {
            return;
        }

        $new = $this->hasItemPrices($product->getData('price_type') ?? $stored?->getData('price_type'))
            ? $this->priceRows->bundleItems((array) $options)
            : [];
        $old = $stored !== null && $this->hasItemPrices($stored->getData('price_type'))
            ? $this->priceRows->bundleItems((array) $this->bundleOptions($stored))
            : [];

        if (!$this->priceRows->same($new, $old)) {
            $this->refuse('bundle_selections');
        }
    }

    /**
     * @return \Magento\Bundle\Api\Data\OptionInterface[]|null
     */
    private function bundleOptions(Product $product): ?array
    {
        /** @var \Magento\Catalog\Api\Data\ProductExtensionInterface|null $extension */
        $extension = $product->getExtensionAttributes();

        return $extension?->getBundleProductOptions();
    }

    /** A dynamic bundle takes its prices from the products in it. */
    private function hasItemPrices(mixed $priceType): bool
    {
        return (int) $priceType !== BundlePrice::PRICE_TYPE_DYNAMIC;
    }

    /**
     * The product as stored for the store view being saved, or null when it does not exist yet.
     */
    private function storedProduct(Product $product): ?Product
    {
        $storeId = (int) $this->storeManager->getStore($product->getStoreId())->getId();
        $id = $product->getId();
        $sku = (string) $product->getSku();

        if (!$id && $sku === '') {
            return null;
        }

        try {
            /** @var Product $stored */
            $stored = $id
                ? $this->productRepository->getById($id, false, $storeId, true)
                : $this->productRepository->get($sku, false, $storeId, true);
        } catch (NoSuchEntityException) {
            return null;
        }

        return $stored;
    }

    private function refuse(string $field): never
    {
        throw new AuthorizationException(__('Not enough permissions to edit the product field "%1".', $field));
    }
}
