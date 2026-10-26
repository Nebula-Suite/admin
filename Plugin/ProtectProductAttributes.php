<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Form\Model\Field\FieldAclGuard;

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
        private readonly ProductRepositoryInterface $productRepository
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
        $this->assertMayChange($result);

        return $result;
    }

    /**
     * @throws AuthorizationException
     */
    public function assertMayChange(ProductInterface $product): void
    {
        $protected = $this->guard->getUneditableAttributes();

        if ($protected === []) {
            return;
        }

        $changed = $this->firstChanged($product, $protected);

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
    private function firstChanged(ProductInterface $product, array $protected): ?string
    {
        $stored = $this->storedValues($product);

        foreach ($protected as $code) {
            if (!$this->carriesValueFor($product, $code)) {
                // Absent from the payload. Not a change — this is the whole
                // point of diffing rather than stripping.
                continue;
            }

            $new = $this->newValue($product, $code);

            if ($stored === null) {
                // A new product: any value at all for a protected attribute is
                // an attempt to set one. Empty is not, so a form that simply
                // omits the field still saves.
                if ($new !== null && $new !== '') {
                    return $code;
                }
                continue;
            }

            if (!$this->sameValue($new, $stored[$code] ?? null)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Values as currently stored, or null for a product that does not exist yet.
     *
     * @return array<string, mixed>|null
     */
    private function storedValues(ProductInterface $product): ?array
    {
        $sku = (string) $product->getSku();

        if ($sku === '') {
            return null;
        }

        try {
            // forceReload, because the repository's identity map may already
            // hold the very instance being saved — comparing a product to
            // itself would find no change and wave everything through.
            $old = $this->productRepository->get($sku, false, null, true);
        } catch (NoSuchEntityException) {
            return null;
        }

        $values = $old->getData();

        /** @var \Magento\CatalogInventory\Api\Data\StockItemInterface|null $stockItem */
        $stockItem = $old->getExtensionAttributes()?->getStockItem();
        if ($stockItem !== null) {
            $values['qty'] = $stockItem->getQty();
            $values['is_in_stock'] = $stockItem->getIsInStock();
        }

        return $values;
    }

    /**
     * Whether this payload says anything at all about the attribute.
     */
    private function carriesValueFor(ProductInterface $product, string $code): bool
    {
        if ($code === 'qty' || $code === 'is_in_stock') {
            return $this->stockValue($product, $code) !== null;
        }

        if ($product->hasData($code)) {
            return true;
        }

        return $product->getCustomAttribute($code) !== null;
    }

    private function newValue(ProductInterface $product, string $code): mixed
    {
        if ($code === 'qty' || $code === 'is_in_stock') {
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
            return $code === 'qty' ? $stockItem->getQty() : $stockItem->getIsInStock();
        }

        return null;
    }

    /**
     * Loose on purpose: a form posts "9.9900" where the database holds 9.99, and
     * "1" where it holds true. A strict comparison would call every save a
     * change and lock a permitted admin out of their own product.
     */
    private function sameValue(mixed $new, mixed $old): bool
    {
        if ($new === null || $new === '') {
            return $old === null || $old === '';
        }

        if (is_numeric($new) && is_numeric($old)) {
            return abs((float) $new - (float) $old) < 0.00001;
        }

        return (string) $new === (string) $old;
    }
}
