<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Strategy;

use Nebula\Merchandiser\Api\V1\OrderStrategyInterface;

/**
 * The order a person chose. The identity function, and the free package's only
 * strategy: everything else in the pool comes from Nebula Pro.
 *
 * It exists as a real entry rather than as a `null` case so the pool is never
 * empty and the toolbar never has to special-case "no strategies installed".
 */
class ManualStrategy implements OrderStrategyInterface
{
    public const CODE = 'manual';

    public function getCode(): string
    {
        return self::CODE;
    }

    public function getLabel(): string
    {
        return 'Manual';
    }

    /**
     * @param list<int> $productIds
     * @return list<int>
     */
    public function order(array $productIds, int $categoryId, int $storeId): array
    {
        return $productIds;
    }
}
