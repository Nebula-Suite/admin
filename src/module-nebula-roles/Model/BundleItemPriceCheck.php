<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Bundle\Model\Product\Price as BundlePrice;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;

/**
 * Compares bundle items that are written one by one with the items the bundle holds.
 */
class BundleItemPriceCheck
{
    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly UserContextInterface $userContext,
        private readonly ProductLinkManagementInterface $linkManagement,
        private readonly PriceRows $priceRows,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadataPool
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
     * Read from the tables, so that every stored item counts at any store view.
     *
     * @return array<int, int> option id by item id
     */
    private function pricedItems(string $sku): array
    {
        /** @var Product $product */
        $product = $this->productRepository->get($sku, true);
        if ((int) $product->getData('price_type') === BundlePrice::PRICE_TYPE_DYNAMIC) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['item' => $this->resource->getTableName('catalog_product_bundle_selection')], ['selection_id', 'option_id'])
            ->joinLeft(
                ['website' => $this->resource->getTableName('catalog_product_bundle_selection_price')],
                'website.selection_id = item.selection_id',
                []
            )
            ->where(
                'item.parent_product_id = ?',
                (int) $product->getData($this->metadataPool->getMetadata(ProductInterface::class)->getLinkField())
            )
            ->where('item.selection_price_value <> 0 OR website.selection_price_value <> 0');

        return array_map(intval(...), $connection->fetchPairs($select));
    }

    private function isRestricted(): bool
    {
        return (bool) $this->userContext->getUserId() && !$this->guard->isEditable('price');
    }

    private function refuse(): never
    {
        throw new AuthorizationException(
            __('Not enough permissions to edit the product field "%1".', 'bundle_selections')
        );
    }
}
