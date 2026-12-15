<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine;

use Nebula\UiBridge\Api\NodeConverterInterface;

class ConverterRegistry
{
    /** @param array<string, \Nebula\UiBridge\Api\NodeConverterInterface> $converters */
    public function __construct(
        private readonly array $converters
    ) {
    }

    public function resolve(NodeContext $node): ?NodeConverterInterface
    {
        $converter = $this->converters[$node->componentType] ?? null;
        if ($converter === null) {
            return null;
        }
        return $converter->supports($node) ? $converter : null;
    }

    public function isKnown(NodeContext $node): bool
    {
        return isset($this->converters[$node->componentType]);
    }
}
