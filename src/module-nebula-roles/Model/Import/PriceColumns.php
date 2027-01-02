<?php

declare(strict_types=1);

namespace Nebula\Roles\Model\Import;

use Magento\Bundle\Model\Product\Type as BundleType;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\Downloadable\Model\Product\Type as DownloadableType;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;

/**
 * Finds the column of a product import row that changes a price which is no product attribute, or the setting
 * that decides which of those prices count.
 */
class PriceColumns
{
    public function __construct(
        private readonly CustomOptionsColumn $customOptions,
        private readonly TierPriceColumns $tierPrices,
        private readonly BundleColumns $bundle,
        private readonly DownloadableLinksColumn $links,
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadataPool
    ) {
    }

    /**
     * @param array<string, mixed> $row
     * @param StoredProduct|null $stored null when the product does not exist yet
     * @param bool $isReplace whether the product is created again from the file, without what it holds now
     */
    public function findChanged(ImportProduct $import, array $row, ?StoredProduct $stored, bool $isReplace): ?string
    {
        $linkId = $isReplace ? null : $stored?->linkId;
        $type = $isReplace || $stored === null ? (string) ($row['product_type'] ?? '') : $stored->type;

        if ($this->customOptions->changesPrice($import, $row, $linkId)) {
            return 'custom_options';
        }
        if ($this->tierPrices->changesPrice($row, $linkId)) {
            return 'tier_price';
        }
        if ($type === BundleType::TYPE_CODE) {
            return $this->findChangedBundleColumn($import, $row, $stored, $linkId, $isReplace);
        }

        return $type === DownloadableType::TYPE_DOWNLOADABLE && (
            $stored !== null && $this->links->changesPurchaseMode($import, $row, $stored->purchasedSeparately)
            || $this->links->changesPrice($import, $row, $linkId)
        ) ? 'downloadable_links' : null;
    }

    public function hasPriceRows(int $linkId): bool
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(...);
        $linkField = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();

        $selects = [
            $connection->select()
                ->from($table('catalog_product_entity_tier_price'), ['value_id'])
                ->where($linkField . ' = ?', $linkId),
            $connection->select()
                ->from(['item' => $table('catalog_product_option')], ['option_id'])
                ->join(['price' => $table('catalog_product_option_price')], 'price.option_id = item.option_id', [])
                ->where('item.product_id = ?', $linkId)
                ->where('price.price <> 0'),
            $connection->select()
                ->from(['item' => $table('catalog_product_option')], ['option_id'])
                ->join(['value' => $table('catalog_product_option_type_value')], 'value.option_id = item.option_id', [])
                ->join(
                    ['price' => $table('catalog_product_option_type_price')],
                    'price.option_type_id = value.option_type_id',
                    []
                )
                ->where('item.product_id = ?', $linkId)
                ->where('price.price <> 0'),
            $connection->select()
                ->from($table('catalog_product_bundle_selection'), ['selection_id'])
                ->where('parent_product_id = ?', $linkId)
                ->where('selection_price_value <> 0'),
            $connection->select()
                ->from($table('catalog_product_bundle_selection_price'), ['selection_id'])
                ->where('parent_product_id = ?', $linkId)
                ->where('selection_price_value <> 0'),
            $connection->select()
                ->from(['item' => $table('downloadable_link')], ['link_id'])
                ->join(['price' => $table('downloadable_link_price')], 'price.link_id = item.link_id', [])
                ->where('item.product_id = ?', $linkId)
                ->where('price.price <> 0'),
        ];

        foreach ($selects as $select) {
            if ((int) $connection->fetchOne($select->limit(1)) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function findChangedBundleColumn(
        ImportProduct $import,
        array $row,
        ?StoredProduct $stored,
        ?int $linkId,
        bool $isReplace
    ): ?string {
        if ($stored !== null && $this->bundle->changesPriceType($row, $stored->priceType, $isReplace)) {
            return 'bundle_price_type';
        }

        return $this->bundle->changesPrice($import, $row, $linkId) ? 'bundle_values' : null;
    }
}
