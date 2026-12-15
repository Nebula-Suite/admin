<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Source;

use Nebula\ProductLabel\Model\Storefront\ProductFacts;

/**
 * Products that cannot be bought.
 */
class OutOfStockSource implements SourceMatcherInterface
{
    public function label(): string
    {
        return 'Out of stock products';
    }

    public function needsFacts(): bool
    {
        return true;
    }

    public function prefetch(array $productIds): void
    {
    }

    public function matches(array $label, ?ProductFacts $facts, int $productId): bool
    {
        return $facts !== null && !$facts->salable;
    }
}
