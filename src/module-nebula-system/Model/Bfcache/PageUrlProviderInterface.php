<?php

declare(strict_types=1);

namespace Nebula\System\Model\Bfcache;

/**
 * Supplies the storefront pages to probe.
 */
interface PageUrlProviderInterface
{
    /**
     * @return array<string, string> Page label (home, category, product, cart) to absolute URL.
     */
    public function getUrls(): array;
}
