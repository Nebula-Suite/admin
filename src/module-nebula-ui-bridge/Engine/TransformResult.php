<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine;

final class TransformResult
{
    /**
     * @param array<int|string, mixed> $definition a map, or a list when the root node yields several entries
     * @param list<\Nebula\UiBridge\Engine\UnsupportedNode> $markers
     */
    public function __construct(
        public readonly array $definition,
        public readonly array $markers
    ) {
    }
}
