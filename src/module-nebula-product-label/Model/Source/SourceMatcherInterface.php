<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Source;

use Nebula\ProductLabel\Model\Storefront\ProductFacts;

/**
 * One way of deciding which products carry a label, registered in the SourcePool under the code the
 * label stores in its source column (16 characters at most).
 *
 * A label here is the array ActiveLabels caches, not the entity.
 *
 * @api
 */
interface SourceMatcherInterface
{
    /**
     * What the form select and the grid show for this source.
     *
     * @return string
     */
    public function label(): string;

    /**
     * Whether matches() reads the product facts, so a listing that shows no such label skips them.
     *
     * @return bool
     */
    public function needsFacts(): bool;

    /**
     * Load what matches() needs for these products in one go, so a card costs no query. Called with
     * every product of a loaded collection, and again for a product that arrives on its own.
     *
     * @param int[] $productIds
     * @return void
     */
    public function prefetch(array $productIds): void;

    /**
     * Whether a label of this source applies to one product.
     *
     * @param array<string, mixed> $label
     * @param ProductFacts|null $facts null when no label of an automatic source is in play
     * @param int $productId
     * @return bool
     */
    public function matches(array $label, ?ProductFacts $facts, int $productId): bool;
}
