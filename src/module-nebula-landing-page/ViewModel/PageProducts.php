<?php

declare(strict_types=1);

namespace Nebula\LandingPage\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Component\Model\Selection\SelectionSourceRegistry;

/**
 * Turns a landing page's stored SKU list into the rows the selection component shows as chips.
 *
 * The stored value stays a list of SKUs rather than product ids, because a SKU is what a merchant
 * recognises, what an import speaks, and what survives a product being deleted and recreated. The
 * catalog_product selection source already resolves by SKU, so nothing has to be converted.
 */
class PageProducts implements ArgumentInterface
{
    private const SOURCE = 'catalog_product';

    public function __construct(private readonly SelectionSourceRegistry $sources)
    {
    }

    /**
     * @return array<int, array<string, mixed>> rows in the order the merchant wrote them
     */
    public function getSelectedProducts(?string $skuList): array
    {
        $skus = $this->split($skuList);

        if ($skus === [] || !$this->sources->has(self::SOURCE)) {
            return [];
        }

        $rows = $this->sources->get(self::SOURCE)->resolve($skus);

        // resolve() returns collection order, and the merchant's order is the one that matters,
        // so the rows are put back into the order the SKUs were written in.
        $bySku = [];
        foreach ($rows as $row) {
            $bySku[(string) ($row['sku'] ?? '')] = $row;
        }

        $ordered = [];
        foreach ($skus as $sku) {
            if (isset($bySku[$sku])) {
                $ordered[] = $bySku[$sku];
            }
        }

        return $ordered;
    }

    /**
     * @return string[]
     */
    private function split(?string $skuList): array
    {
        if ($skuList === null || trim($skuList) === '') {
            return [];
        }

        // Newlines are how the column stores it; commas are what a paste from a spreadsheet gives.
        $parts = preg_split('~[\r\n,]+~', $skuList) ?: [];
        $parts = array_map('trim', $parts);

        return array_values(array_filter($parts, static fn (string $s): bool => $s !== ''));
    }
}
