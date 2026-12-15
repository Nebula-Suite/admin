<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Source;

use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\Storefront\ManualAssignments;
use Nebula\ProductLabel\Model\Storefront\ProductFacts;

/**
 * Labels assigned to products by hand.
 */
class ManualSource implements SourceMatcherInterface
{
    public function __construct(private readonly ManualAssignments $assignments)
    {
    }

    public function label(): string
    {
        return 'Products picked by hand';
    }

    public function needsFacts(): bool
    {
        return false;
    }

    public function prefetch(array $productIds): void
    {
        $this->assignments->prefetch($productIds);
    }

    public function matches(array $label, ?ProductFacts $facts, int $productId): bool
    {
        return in_array((int) $label[LabelInterface::LABEL_ID], $this->assignments->labelIdsFor($productId), true);
    }
}
