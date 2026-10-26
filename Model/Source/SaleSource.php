<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Source;

use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\Storefront\ProductFacts;

/**
 * Products with a discount of at least the label's minimum.
 */
class SaleSource implements SourceMatcherInterface
{
    public function label(): string
    {
        return 'Products on sale';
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
        return $facts !== null && $facts->discountPercent() > 0
            && $facts->discountPercent() >= (int) ($label[LabelInterface::SALE_MIN_PERCENT] ?? 0);
    }
}
