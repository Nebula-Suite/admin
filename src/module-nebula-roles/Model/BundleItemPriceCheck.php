<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;

/**
 * Compares bundle items that are written one by one with the items the bundle holds.
 */
class BundleItemPriceCheck
{
    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly ActingUser $actingUser,
        private readonly ProductLinkManagementInterface $linkManagement,
        private readonly PriceRows $priceRows,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly PricedBundleItems $pricedBundleItems
    ) {
    }

    /**
     * @param object[] $links bundle links; their interface leaves out that an unsent price is null
     * @throws AuthorizationException
     */
    public function assertUnchanged(string $sku, array $links): void
    {
        if ($links === [] || !$this->isRestricted()) {
            return;
        }

        if ($this->priceRows->repeatsBundleItem($links)) {
            $this->refuse();
        }

        /** @var array<int, object> $stored */
        $stored = [];
        foreach ($this->linkManagement->getChildren($sku) as $link) {
            $stored[(int) $link->getId()] = $link;
        }

        foreach ($links as $link) {
            $current = $stored[(int) $link->getId()] ?? null;
            $new = clone $link;

            // Core keeps the stored value of a field that is not sent.
            if ($current !== null) {
                $new->setPrice($link->getPrice() ?? $current->getPrice());
                $new->setPriceType($link->getPriceType() ?? $current->getPriceType());
            }

            $old = $current === null ? [] : $this->priceRows->bundleItem($current);
            if (!$this->priceRows->same($this->priceRows->bundleItem($new), $old)) {
                $this->refuse();
            }
        }

        $swapped = $this->priceRows->itemsWithAnotherProduct($links, $stored);
        if ($swapped !== [] && array_intersect($swapped, array_keys($this->pricedItems($sku))) !== []) {
            $this->refuse();
        }
    }

    /**
     * Every stored item with a price has to be among the ones that are kept.
     *
     * @throws AuthorizationException
     */
    public function assertItemRemovable(string $sku, int $optionId, string $childSku): void
    {
        if (!$this->isRestricted()) {
            return;
        }

        $kept = [];
        foreach ($this->linkManagement->getChildren($sku) as $link) {
            if ((int) $link->getOptionId() !== $optionId || strcasecmp((string) $link->getSku(), $childSku) !== 0) {
                $kept[] = (int) $link->getId();
            }
        }

        if (array_diff(array_keys($this->pricedItems($sku)), $kept) !== []) {
            $this->refuse();
        }
    }

    /**
     * @throws AuthorizationException
     */
    public function assertOptionRemovable(string $sku, int $optionId): void
    {
        if ($this->isRestricted() && in_array($optionId, $this->pricedItems($sku), true)) {
            $this->refuse();
        }
    }

    /**
     * @return array<int, int> option id by item id
     */
    private function pricedItems(string $sku): array
    {
        /** @var Product $product */
        $product = $this->productRepository->get($sku, true);

        return $this->pricedBundleItems->get($product);
    }

    private function isRestricted(): bool
    {
        return $this->actingUser->getUserId() !== null && !$this->guard->isEditable('price');
    }

    private function refuse(): never
    {
        throw new AuthorizationException(
            __('Not enough permissions to edit the product field "%1".', 'bundle_selections')
        );
    }
}
