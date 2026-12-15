<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Storefront;

/**
 * What the automatic sources need to know about one product, read from data the product card
 * already carries. Nothing here queries.
 */
class ProductFacts
{
    /** Absorbs float noise, so 20% off reads as 20 and not 19.999. */
    private const EPSILON = 1e-9;

    /**
     * @param bool $isNew inside the product's Set Product as New window today
     * @param string|null $newTo the last day of that window, Y-m-d, store time
     * @param float $regularPrice
     * @param float $finalPrice
     * @param bool $salable
     */
    public function __construct(
        public readonly bool $isNew,
        public readonly ?string $newTo,
        public readonly float $regularPrice,
        public readonly float $finalPrice,
        public readonly bool $salable
    ) {
    }

    /**
     * Whole percent off the regular price, rounded down so a label never claims more than is given.
     *
     * @return int
     */
    public function discountPercent(): int
    {
        if ($this->regularPrice <= 0.0 || $this->finalPrice >= $this->regularPrice) {
            return 0;
        }

        return (int) floor(($this->regularPrice - $this->finalPrice) / $this->regularPrice * 100 + self::EPSILON);
    }

    /**
     * @return float
     */
    public function discountAmount(): float
    {
        return max(0.0, $this->regularPrice - $this->finalPrice);
    }
}
