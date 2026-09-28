<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine;

final class NodeResult
{
    /**
     * @param array<int|string, mixed> $output Nebula-shaped fragment for this node: a map, or a list
     *                                        (mass actions, filters) when the node yields several entries
     * @param list<\Nebula\UiBridge\Engine\UnsupportedNode> $markers
     */
    public function __construct(
        public readonly array $output,
        public readonly array $markers = []
    ) {
    }
}
