<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Assignment;

use Magento\Framework\Exception\LocalizedException;
use Nebula\Merchandiser\Api\V1\StoreOrderInterface;

/**
 * The free package's store order: there is none, every store view shows the
 * category's one global order.
 *
 * Refusing a write rather than quietly writing the global order is deliberate. A
 * caller that asks for a store view's order and gets the global one changed
 * instead has edited every store view while believing it edited one.
 */
class GlobalOrderOnly implements StoreOrderInterface
{
    public function isSupported(): bool
    {
        return false;
    }

    public function storeIds(int $categoryId): array
    {
        return [];
    }

    public function positions(int $categoryId, int $storeId, array $global): array
    {
        return $global;
    }

    public function move(int $categoryId, int $storeId, array $moves, array $global): void
    {
        throw $this->unsupported();
    }

    public function reset(int $categoryId, int $storeId): void
    {
        throw $this->unsupported();
    }

    private function unsupported(): LocalizedException
    {
        return new LocalizedException(__('This install keeps one product order for every store view.'));
    }
}
