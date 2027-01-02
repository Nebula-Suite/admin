<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;

/**
 * Compares the prices of downloadable links with the stored ones.
 */
class DownloadableLinkPriceCheck
{
    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly ActingUser $actingUser,
        private readonly ResourceConnection $resource
    ) {
    }

    public function isRestricted(): bool
    {
        return $this->actingUser->getUserId() !== null && !$this->guard->isEditable('price');
    }

    /**
     * @param object[] $links
     * @param int $websiteId the website the prices are written to, 0 for the default price
     * @param bool $isNewProduct a new product gets new links, whatever id they came with
     * @throws AuthorizationException
     */
    public function assertUnchanged(array $links, int $websiteId, bool $isNewProduct = false): void
    {
        $stored = $isNewProduct
            ? []
            : $this->stored(array_map(static fn (object $link): int => (int) $link->getId(), $links));

        foreach ($links as $link) {
            $prices = $stored[(int) $link->getId()] ?? [];
            $current = $prices[$websiteId] ?? $prices[0] ?? 0;

            // Core stores an omitted price as 0.
            if (!ValueComparator::same($link->getPrice() ?: 0, $current)) {
                $this->refuse();
            }
        }
    }

    /**
     * Core deletes each stored link whose id is not sent in exactly the same form, so the ids are not cast.
     *
     * @param object[] $links
     * @param object[] $storedLinks
     * @throws AuthorizationException
     */
    public function assertPricedKept(array $links, array $storedLinks): void
    {
        $ids = static fn (array $links): array => array_map(
            static fn (object $link): string => (string) $link->getId(),
            $links
        );

        $this->assertRemovable(array_map(intval(...), array_diff($ids($storedLinks), $ids($links))));
    }

    /**
     * @param int[] $linkIds
     * @throws AuthorizationException
     */
    public function assertRemovable(array $linkIds): void
    {
        foreach ($this->stored($linkIds) as $prices) {
            if (array_filter($prices, static fn (string $price): bool => (float) $price !== 0.0) !== []) {
                $this->refuse();
            }
        }
    }

    /**
     * @param int[] $linkIds
     * @return array<int, array<int, string>> price by link and website
     */
    private function stored(array $linkIds): array
    {
        $linkIds = array_filter($linkIds);
        if ($linkIds === []) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()
                ->from($this->resource->getTableName('downloadable_link_price'), ['link_id', 'website_id', 'price'])
                ->where('link_id IN (?)', $linkIds, \Zend_Db::INT_TYPE)
        );

        $prices = [];
        foreach ($rows as $row) {
            $prices[(int) $row['link_id']][(int) $row['website_id']] = (string) $row['price'];
        }

        return $prices;
    }

    private function refuse(): never
    {
        throw new AuthorizationException(
            __('Not enough permissions to edit the product field "%1".', 'downloadable_links')
        );
    }
}
