<?php

declare(strict_types=1);

namespace Nebula\System\Model\Bfcache;

/**
 * Reads the response headers of one storefront URL without following redirects.
 */
interface HeaderFetcherInterface
{
    /**
     * @param string $url Absolute URL.
     * @param string|null $cookie Raw Cookie header value, null for a logged out visitor.
     * @return array{status: int, headers: array<string, string>}
     */
    public function fetch(string $url, ?string $cookie = null): array;
}
