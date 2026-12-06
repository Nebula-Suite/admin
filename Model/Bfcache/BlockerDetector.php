<?php

declare(strict_types=1);

namespace Nebula\System\Model\Bfcache;

/**
 * Names the response headers that stop a browser from putting a page in its back/forward cache.
 */
class BlockerDetector
{
    public const NO_STORE = 'cache-control-no-store';

    /**
     * @param array<string, string> $headers Response headers, names lower case.
     * @return list<string> Blocker codes, empty when the document is eligible.
     */
    public function detect(array $headers): array
    {
        $blockers = [];
        $directives = array_map('trim', explode(',', strtolower($headers['cache-control'] ?? '')));
        if (in_array('no-store', $directives, true)) {
            $blockers[] = self::NO_STORE;
        }

        return $blockers;
    }
}
