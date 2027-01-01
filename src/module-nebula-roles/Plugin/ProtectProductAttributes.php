<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Attribute\ScopeOverriddenValue;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\StockValues;
use Nebula\Roles\Model\ValueComparator;

/**
 * The half of field-level product ACL that actually enforces.
 *
 * The form omits a protected field (see FieldAclGuard), and that stops nobody:
 * a POST is a POST, and the API and import paths never rendered a form at all.
 * So this re-checks on save, from a plugin on the repository, which is the same
 * place and the same shape core uses for `Magento_Catalog::edit_product_design`
 * — `Model\Product\Authorization::authorizeSavingOf()`. Copying that shape is
 * deliberate: it is the one field gate Magento ships and it is done properly.
 *
 * DIFF, NEVER STRIP. The obvious implementation — unset the protected keys
 * before save — is wrong and destructive: a partial payload that never carried
 * `price` would have its price wiped, and an integration that legitimately sends
 * a subset would silently lose data. So an attribute the payload does not carry
 * is not a change, and an attribute whose value equals the stored one is not a
 * change either. Only a real difference is refused.
 */
class ProtectProductAttributes
{
    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly UserContextInterface $userContext,
        private readonly ScopeOverriddenValue $scopeOverriddenValue,
        private readonly EavConfig $eavConfig,
        private readonly StoreManagerInterface $storeManager
    ) {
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
        $this->assertMayChange($product);

        return [$product, $saveOptions];
    }

    /**
     * The admin form.
     *
     * `Magento\Catalog\Controller\Adminhtml\Product\Save` calls
     * `$product->save()` on the MODEL — not the repository — so the repository
     * plugin above never runs on the busiest path there is. The save-side guard
     * was therefore not guarding the admin form at all, which a Playwright POST
     * proved by changing a price it had no permission to change.
     *
     * Hooking the initialization helper is what core does for the same problem
     * (see Controller/Adminhtml/Product/Initialization/Helper.php, which calls
     * its own authorizeSavingOf there). It runs after the POST has been merged
     * into the product and before anything saves it, which is exactly where a
     * diff belongs.
     *
     * @throws AuthorizationException
     */
    public function afterInitialize(
        \Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper $subject,
        \Magento\Catalog\Model\Product $result
    ): \Magento\Catalog\Model\Product {
        $this->assertMayChange($result, true);

        return $result;
    }

    /**
     * @param bool $fromForm whether the product was built from the admin form, the only caller with a
     *     "Use Default Value" box
     * @throws AuthorizationException
     */
    public function assertMayChange(ProductInterface $product, bool $fromForm = false): void
    {
        // No user means no subject to authorise: ACL answers false to everything
        // then, which would refuse every CLI, bootstrap or import save.
        if (!$this->userContext->getUserId()) {
            return;
        }

        $protected = $this->guard->getUneditableAttributes();

        if ($protected === []) {
            return;
        }

        $changed = $this->firstChanged($product, $protected, $fromForm);

        if ($changed !== null) {
            throw new AuthorizationException(
                __('Not enough permissions to edit the product field "%1".', $changed)
            );
        }
    }

    /**
     * The first protected attribute whose value this save would change, or null.
     *
     * @param array<int, string> $protected
     */
    private function firstChanged(ProductInterface $product, array $protected, bool $fromForm): ?string
    {
        $storeId = $this->storeIdOf($product);
        $old = $this->storedProduct($product, $storeId);
        $stored = $old === null ? null : $this->storedValues($old);

        foreach ($protected as $code) {
            if (!$this->carriesValueFor($product, $code)) {
                // Absent from the payload. Not a change — this is the whole
                // point of diffing rather than stripping.
                continue;
            }

            $new = $this->newValue($product, $code);

            if ($old === null || $stored === null) {
                // A new product: any value at all for a protected attribute is
                // an attempt to set one. Empty is not, so a form that simply
                // omits the field still saves.
                if ($new !== null && $new !== '') {
                    return $code;
                }
                continue;
            }

            if (
                !ValueComparator::same($new, $stored[$code] ?? null)
                && !$this->followsConfig($product, $stored, $code)
                && !($fromForm && $this->staysInherited($old, $protected, $code, $new, $storeId))
            ) {
                return $code;
            }
        }

        return null;
    }

    /**
     * A "Use Config" field stays one. A REST read answers it with the configured value rather than
     * the stored one, so sending that back is not a change.
     *
     * @param array<string, mixed> $stored
     */
    private function followsConfig(ProductInterface $product, array $stored, string $code): bool
    {
        $flag = $code === 'enable_qty_increments' ? 'use_config_enable_qty_inc' : 'use_config_' . $code;

        return in_array($flag, StockValues::USE_CONFIG, true)
            && !empty($stored[$flag])
            && !empty($this->stockValue($product, $flag));
    }

    /**
     * "Use Default Value" on a store view that has no value of its own. Core turns it into null or false,
     * which deletes the store view's value: nothing there to lose. A global attribute has only the one
     * value, so there the same null deletes it for every store view.
     *
     * @param ProductInterface $old the product as stored
     * @param array<int, string> $protected
     */
    private function staysInherited(
        ProductInterface $old,
        array $protected,
        string $code,
        mixed $new,
        int $storeId
    ): bool {
        if (($new !== null && $new !== false) || $storeId === Store::DEFAULT_STORE_ID || !$old instanceof Product) {
            return false;
        }

        $attribute = $this->attribute($code);
        if ($attribute === null || $attribute->isScopeGlobal()) {
            return false;
        }

        // It remembers its answers for the whole process, and one process can save many times.
        $this->scopeOverriddenValue->clearAttributesValues(ProductInterface::class, $old);

        return !$this->hasOwnValue($old, $code, $storeId)
            && !$this->overwritesOtherScopes($old, $protected, $storeId);
    }

    /**
     * Saving a store view writes its website attributes to every store view of the website, so a sibling
     * that holds a value this store view lacks would lose it. With a single store view core writes every
     * value to the default scope instead, over the default value.
     *
     * @param array<int, string> $protected
     */
    private function overwritesOtherScopes(Product $old, array $protected, int $storeId): bool
    {
        $singleStore = $this->storeManager->hasSingleStore();

        foreach ($protected as $code) {
            $hasOwn = $this->hasOwnValue($old, $code, $storeId);

            if ($singleStore && $hasOwn) {
                return true;
            }

            if ($hasOwn || !$this->attribute($code)?->isScopeWebsite()) {
                continue;
            }

            foreach ($this->websiteStoreIds($storeId) as $id) {
                if ($this->hasOwnValue($old, $code, $id)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function hasOwnValue(Product $old, string $code, int $storeId): bool
    {
        return $this->scopeOverriddenValue->containsValue(ProductInterface::class, $old, $code, $storeId);
    }

    private function attribute(string $code): ?Attribute
    {
        $attribute = $this->eavConfig->getAttribute(Product::ENTITY, $code);

        return $attribute instanceof Attribute ? $attribute : null;
    }

    /**
     * @return array<int, int>
     */
    private function websiteStoreIds(int $storeId): array
    {
        $websiteId = (int) $this->storeManager->getStore($storeId)->getWebsiteId();
        $ids = [];
        foreach ($this->storeManager->getStores() as $store) {
            if ((int) $store->getWebsiteId() === $websiteId) {
                $ids[] = (int) $store->getId();
            }
        }

        return $ids;
    }

    /**
     * The store view this save writes to. The product's own store id decides, not the current store: a
     * request can post `product[store_id]`, as an id or as a store code.
     */
    private function storeIdOf(ProductInterface $product): int
    {
        return (int) $this->storeManager->getStore($product->getStoreId())->getId();
    }

    /**
     * The product as stored for that store view, or null when it does not exist yet. The id decides when
     * there is one, because that is the product core writes to: the SKU can be a new one, or another
     * product's.
     */
    private function storedProduct(ProductInterface $product, int $storeId): ?ProductInterface
    {
        $id = $product->getId();
        $sku = (string) $product->getSku();

        if (!$id && $sku === '') {
            return null;
        }

        try {
            // forceReload, because the repository's identity map may already
            // hold the very instance being saved — comparing a product to
            // itself would find no change and wave everything through.
            return $id
                ? $this->productRepository->getById($id, false, $storeId, true)
                : $this->productRepository->get($sku, false, $storeId, true);
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function storedValues(ProductInterface $old): array
    {
        $values = $old->getData();

        /** @var \Magento\CatalogInventory\Api\Data\StockItemInterface|null $stockItem */
        $stockItem = $old->getExtensionAttributes()?->getStockItem();
        if ($stockItem !== null) {
            $values = array_replace($values, StockValues::of($stockItem));
        }

        return $values;
    }

    /**
     * Whether this payload says anything at all about the attribute.
     */
    private function carriesValueFor(ProductInterface $product, string $code): bool
    {
        if (in_array($code, StockValues::CODES, true)) {
            return $this->stockValue($product, $code) !== null;
        }

        if ($product->hasData($code)) {
            return true;
        }

        return $product->getCustomAttribute($code) !== null;
    }

    private function newValue(ProductInterface $product, string $code): mixed
    {
        if (in_array($code, StockValues::CODES, true)) {
            return $this->stockValue($product, $code);
        }

        if ($product->hasData($code)) {
            return $product->getData($code);
        }

        return $product->getCustomAttribute($code)?->getValue();
    }

    /**
     * Quantity and stock status are not EAV attributes — they live on the stock
     * item extension attribute, and the admin form also posts them as plain
     * product data. Read both, so neither route bypasses the check.
     */
    private function stockValue(ProductInterface $product, string $code): mixed
    {
        /*
         * Plain product data wins over the stock item, and the order is the
         * whole of the check.
         *
         * The admin form posts qty as ordinary product data, but a product
         * loaded from the repository always carries a stock item holding the
         * STORED qty. Reading the stock item first therefore compared the stored
         * value against itself, found no difference, and waved a qty change
         * straight through — the gate reported success while enforcing nothing.
         * Caught against the real repository; the unit tests could not see it,
         * because a mocked product has no stock item at all.
         */
        if ($product->hasData($code)) {
            return $product->getData($code);
        }

        /** @var \Magento\CatalogInventory\Api\Data\StockItemInterface|null $stockItem */
        $stockItem = $product->getExtensionAttributes()?->getStockItem();

        if ($stockItem !== null) {
            return StockValues::of($stockItem)[$code] ?? null;
        }

        return null;
    }
}
