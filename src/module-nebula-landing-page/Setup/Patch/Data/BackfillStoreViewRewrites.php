<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Setup\Patch\Data;

use Magento\Framework\Setup\Patch\DataPatchInterface;
use Nebula\LandingPage\Model\UrlRewrite\StoreViewRewrites;

/**
 * Store views created before the store_add observer existed have no rewrites for the pages
 * assigned to all store views.
 */
class BackfillStoreViewRewrites implements DataPatchInterface
{
    public function __construct(private readonly StoreViewRewrites $storeViewRewrites)
    {
    }

    public function apply(): self
    {
        $this->storeViewRewrites->writeAll();

        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
