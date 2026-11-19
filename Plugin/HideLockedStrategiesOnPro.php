<?php

declare(strict_types=1);

namespace Nebula\Upgrade\Plugin;

use Nebula\Core\Model\Edition;
use Nebula\Merchandiser\Model\Strategy\LockedStrategies;

/**
 * Shows no disabled "Order by" teasers on a Pro install, even when a strategy's module is off.
 */
class HideLockedStrategiesOnPro
{
    public function __construct(private readonly Edition $edition)
    {
    }

    /**
     * @param LockedStrategies $subject
     * @param array<string, string> $result
     * @return array<string, string>
     */
    public function afterOptions(LockedStrategies $subject, array $result): array
    {
        return $this->edition->isPro() ? [] : $result;
    }
}
