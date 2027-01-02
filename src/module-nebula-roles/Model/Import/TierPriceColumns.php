<?php

declare(strict_types=1);

namespace Nebula\Roles\Model\Import;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Helper\Data as CatalogData;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Roles\Model\ValueComparator;

/**
 * Compares the `_tier_price_*` columns of a product import row with the stored tier prices.
 */
class TierPriceColumns
{
    private const ALL = 'all';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadataPool,
        private readonly CatalogData $catalogData,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param array<string, mixed> $row
     * @param int|null $linkId null for a product that does not exist yet
     */
    public function changesPrice(array $row, ?int $linkId): bool
    {
        $website = (string) ($row['_tier_price_website'] ?? '');

        if ($website === '') {
            return false;
        }

        try {
            $websiteId = $website === self::ALL || $this->catalogData->isPriceGlobal()
                ? 0
                : (int) $this->storeManager->getWebsite($website)->getId();
        } catch (LocalizedException) {
            return true;
        }

        $group = (string) ($row['_tier_price_customer_group'] ?? '');
        $connection = $this->resource->getConnection();
        $stored = $linkId === null ? false : $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName('catalog_product_entity_tier_price'), ['value'])
                ->where($this->metadataPool->getMetadata(ProductInterface::class)->getLinkField() . ' = ?', $linkId)
                ->where('website_id = ?', $websiteId)
                ->where('all_groups = ?', (int) ($group === self::ALL))
                ->where('customer_group_id = ?', $group === self::ALL ? 0 : (int) $group)
                ->where('qty = ?', (float) ($row['_tier_price_qty'] ?? 0))
        );

        return $stored === false || !ValueComparator::same($row['_tier_price_price'] ?? null, $stored);
    }
}
