<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\SaveGuard;

/**
 * Product types the save guard holds for the rest of this request, read by the type transition plugin.
 */
class HeldTypes
{
    /** @var array<int, string> */
    private array $held = [];

    /**
     * @param int $productId
     * @param string $typeId
     * @return void
     */
    public function hold(int $productId, string $typeId): void
    {
        $this->held[$productId] = $typeId;
    }

    /**
     * @param int $productId
     * @return string|null the held type, or null when the product may change type
     */
    public function get(int $productId): ?string
    {
        return $this->held[$productId] ?? null;
    }
}
