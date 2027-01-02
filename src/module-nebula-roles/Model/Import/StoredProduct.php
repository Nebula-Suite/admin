<?php

declare(strict_types=1);

namespace Nebula\Roles\Model\Import;

/**
 * What a product holds before an import row is written.
 */
final class StoredProduct
{
    /**
     * @param array<string, mixed> $values default values by attribute code
     * @param array<string, array<int, mixed>> $storeValues values by attribute code and store view
     * @param bool $hasPriceRows whether a tier, option, bundle item or link price is stored
     */
    public function __construct(
        public readonly int $linkId,
        public readonly string $type,
        public readonly array $values,
        public readonly array $storeValues = [],
        public readonly mixed $priceType = null,
        public readonly mixed $purchasedSeparately = null,
        public readonly bool $hasPriceRows = false
    ) {
    }

    public function valueAt(string $code, int $storeId): mixed
    {
        return array_key_exists($storeId, $this->storeValues[$code] ?? [])
            ? $this->storeValues[$code][$storeId]
            : $this->values[$code] ?? null;
    }
}
