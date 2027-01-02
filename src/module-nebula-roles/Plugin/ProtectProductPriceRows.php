<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Bundle\Api\Data\OptionInterface;
use Magento\Bundle\Model\Product\Price as BundlePrice;
use Magento\Bundle\Model\Product\Type as BundleType;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\TypeTransitionManager;
use Magento\Downloadable\Model\Product\Type as DownloadableType;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\ActingUser;
use Nebula\Roles\Model\CustomOptionPriceCheck;
use Nebula\Roles\Model\DownloadableLinkPriceCheck;
use Nebula\Roles\Model\PricedBundleItems;
use Nebula\Roles\Model\PriceRows;
use Nebula\Roles\Model\ValueComparator;

/**
 * Asks for the price permission on the prices that are rows of their own rather than product attributes:
 * tier prices, custom option prices, bundle item prices and downloadable link prices. Also on the
 * attributes that decide which of those prices count. Values sent back unchanged are accepted.
 */
class ProtectProductPriceRows
{
    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ActingUser $actingUser,
        private readonly StoreManagerInterface $storeManager,
        private readonly RequestInterface $request,
        private readonly PriceRows $priceRows,
        private readonly PricedBundleItems $pricedBundleItems,
        private readonly CustomOptionPriceCheck $customOptions,
        private readonly DownloadableLinkPriceCheck $linkPrices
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
            $this->keepOptionsNotShown($result);
            $this->assertUnchanged($result);
            // The form shows an all websites row as one of the opened website, and core would store it as that.
            $result->unsetData('tier_price');
        }

        return $result;
    }

    /**
     * The admin form settles the product type here, after the helper. A downloadable product keeps its priced
     * links: without any link row they are deleted, and as another type it no longer sells them. A bundle as
     * another type no longer sells its priced items.
     *
     * @param TypeTransitionManager $subject
     * @param mixed $result
     * @param Product $product
     * @return void
     * @throws AuthorizationException
     */
    public function afterProcessProduct(TypeTransitionManager $subject, mixed $result, Product $product): void
    {
        $storedType = $product->getOrigData('type_id');
        if (
            !in_array($storedType, [DownloadableType::TYPE_DOWNLOADABLE, BundleType::TYPE_CODE], true)
            || !$this->isRestricted()
        ) {
            return;
        }

        if ($storedType === BundleType::TYPE_CODE) {
            $this->assertBundleTypeKept($product, $this->storedProduct($product));

            return;
        }

        $links = $product->getTypeId() === DownloadableType::TYPE_DOWNLOADABLE
            ? $this->downloadableLinks($product)
            : [];
        $stored = $links === [] ? $this->storedProduct($product) : null;

        if ($stored !== null) {
            $this->linkPrices->assertPricedKept([], $this->downloadableLinks($stored) ?? []);
        }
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
            $this->assertUnchanged($product);
        }

        return [$product, $saveOptions];
    }

    private function isRestricted(): bool
    {
        return $this->actingUser->getUserId() !== null && !$this->guard->isEditable('price');
    }

    /**
     * A form without the options section posts none, which core takes as all of them being removed.
     */
    private function keepOptionsNotShown(Product $product): void
    {
        if (
            !$this->request->getPost('affect_product_custom_options')
            && !isset($this->request->getPost('product')['options'])
        ) {
            $product->unsetData('options');
            $product->setData('options_saved', true);
        }
    }

    private function assertUnchanged(ProductInterface $product): void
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

        // Not getCanSaveCustomOptions(): core saves whatever options the product carries.
        if (
            $product->hasData('options')
            && $this->customOptions->changesPrice((array) $product->getOptions(), (array) $stored?->getOptions())
        ) {
            $this->refuse('options');
        }

        $this->assertPriceModesUnchanged($product, $stored);
        $this->assertBundleUnchanged($product, $stored);
        $this->assertLinksUnchanged($product, $stored);
    }

    /** A new product has no price yet that its mode could change. */
    private function assertPriceModesUnchanged(Product $product, ?Product $stored): void
    {
        foreach ($stored === null ? [] : PriceRows::PRICE_MODES as $code) {
            // A web API request brings these as custom attributes, which hasData() does not see.
            if (
                ($product->hasData($code) || $product->getCustomAttribute($code) !== null)
                && !ValueComparator::same($product->getData($code) ?: 0, $stored->getData($code) ?: 0)
            ) {
                $this->refuse($code);
            }
        }
    }

    /**
     * Checked before anything is written, as core saves the links one by one and deletes the stored ones
     * that are left out. Without any link it deletes none, and as another type the product no longer sells them.
     */
    private function assertLinksUnchanged(Product $product, ?Product $stored): void
    {
        $links = $this->downloadableLinks($product) ?? [];
        $storedLinks = $stored === null ? [] : $this->downloadableLinks($stored) ?? [];

        if ($this->savedType($product, $stored) !== DownloadableType::TYPE_DOWNLOADABLE) {
            $this->linkPrices->assertPricedKept([], $storedLinks);

            return;
        }

        if ($links !== []) {
            $this->linkPrices->assertUnchanged($links, (int) $product->getStore()->getWebsiteId(), $stored === null);
            $this->linkPrices->assertPricedKept($links, $storedLinks);
        }
    }

    /** Core keeps the stored type when an empty one is sent. */
    private function savedType(Product $product, ?Product $stored): ?string
    {
        return $product->getData('type_id') ?: $stored?->getTypeId();
    }

    /** As another type the product no longer sells its items, whose rows stay behind. */
    private function assertBundleTypeKept(Product $product, ?Product $stored): void
    {
        if (
            $stored?->getTypeId() === BundleType::TYPE_CODE
            && $this->savedType($product, $stored) !== BundleType::TYPE_CODE
            && $this->pricedBundleItems->get($stored) !== []
        ) {
            $this->refuse('bundle_selections');
        }
    }

    private function assertBundleUnchanged(Product $product, ?Product $stored): void
    {
        $this->assertBundleTypeKept($product, $stored);

        $options = $this->bundleOptions($product);

        // The same condition core's save handler writes the items under.
        if (
            $this->savedType($product, $stored) !== BundleType::TYPE_CODE
            || ($options === null || $options === []) && !$product->getDropOptions()
        ) {
            return;
        }

        $options = $this->withStoredItems((array) $options, $stored);
        $new = $this->priceRows->bundleItems(
            $options,
            $this->hasItemPrices($product->getData('price_type') ?? $stored?->getData('price_type'))
        );
        $old = $stored === null ? [] : $this->priceRows->bundleItems(
            (array) $this->bundleOptions($stored),
            $this->hasItemPrices($stored->getData('price_type'))
        );

        if (
            $this->priceRows->repeatsBundleOption($options)
            || !$this->priceRows->same($new, $old)
            || $stored !== null && $this->losesPricedItem($options, $stored)
        ) {
            $this->refuse('bundle_selections');
        }
    }

    /**
     * An option sent without its items keeps the stored ones.
     *
     * @param \Magento\Bundle\Api\Data\OptionInterface[] $options
     * @return \Magento\Bundle\Api\Data\OptionInterface[]
     */
    private function withStoredItems(array $options, ?Product $stored): array
    {
        $links = [];
        foreach ($stored === null ? [] : (array) $this->bundleOptions($stored) as $option) {
            $links[(int) $option->getOptionId()] = $option->getProductLinks();
        }

        return array_map(
            static fn (OptionInterface $option): OptionInterface => $option->getProductLinks() === null
                ? (clone $option)->setProductLinks($links[(int) $option->getOptionId()] ?? null)
                : $option,
            $options
        );
    }

    /**
     * Core removes an item together with every item it does not list, in any option of the bundle, and an
     * option together with all items in it. An item that gets another product keeps its prices, including
     * those of other websites.
     *
     * @param \Magento\Bundle\Api\Data\OptionInterface[] $options
     */
    private function losesPricedItem(array $options, Product $stored): bool
    {
        $priced = $this->pricedBundleItems->get($stored);
        if ($priced === []) {
            return false;
        }

        $swapped = $this->priceRows->itemsWithAnotherProduct(
            $this->links($options),
            $this->links((array) $this->bundleOptions($stored))
        );
        if (array_intersect($swapped, array_keys($priced)) !== []) {
            return true;
        }

        $kept = $this->itemOptions($options);
        if (array_diff_assoc($this->itemOptions((array) $this->bundleOptions($stored)), $kept) !== []) {
            return array_diff_assoc($priced, $kept) !== [];
        }

        $keptOptions = array_map(static fn (object $option): int => (int) $option->getOptionId(), $options);

        return array_diff($priced, $keptOptions) !== [];
    }

    /**
     * @param \Magento\Bundle\Api\Data\OptionInterface[] $options
     * @return \Magento\Bundle\Api\Data\LinkInterface[]
     */
    private function links(array $options): array
    {
        return array_merge(...array_values(array_map(
            static fn (object $option): array => array_values($option->getProductLinks() ?? []),
            $options
        )));
    }

    /**
     * @param \Magento\Bundle\Api\Data\OptionInterface[] $options
     * @return array<int, int> option id by item id
     */
    private function itemOptions(array $options): array
    {
        $items = [];

        foreach ($options as $option) {
            foreach ($option->getProductLinks() ?? [] as $link) {
                if ($link->getId()) {
                    $items[(int) $link->getId()] = (int) $option->getOptionId();
                }
            }
        }

        return $items;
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

    /**
     * @return \Magento\Downloadable\Api\Data\LinkInterface[]|null
     */
    private function downloadableLinks(Product $product): ?array
    {
        /** @var \Magento\Catalog\Api\Data\ProductExtensionInterface|null $extension */
        $extension = $product->getExtensionAttributes();

        return $extension?->getDownloadableProductLinks();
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
