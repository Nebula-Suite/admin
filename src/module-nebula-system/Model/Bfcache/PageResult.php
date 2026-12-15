<?php

declare(strict_types=1);

namespace Nebula\System\Model\Bfcache;

/**
 * One probed page for one visitor kind.
 */
class PageResult
{
    /**
     * @param list<string> $blockers
     */
    public function __construct(
        public readonly string $page,
        public readonly string $visitor,
        public readonly string $url,
        public readonly int $status,
        public readonly string $cacheControl,
        public readonly string $fpc,
        public readonly array $blockers,
        public readonly bool $counts
    ) {
    }

    public function isBlocked(): bool
    {
        return $this->blockers !== [];
    }
}
