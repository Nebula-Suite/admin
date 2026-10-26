<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Selection;

use Nebula\Component\Api\V1\SelectionSourceInterface;

/**
 * Alias -> SelectionSource map, populated via di.xml (same pattern as
 * WidgetChooserRegistry and CollectionRegistry). Third parties add a source by
 * contributing to the `sources` argument in their module's di.xml.
 */
class SelectionSourceRegistry
{
    /**
     * @param array<string, SelectionSourceInterface> $sources
     */
    public function __construct(
        private readonly array $sources = []
    ) {
    }

    public function has(string $alias): bool
    {
        return isset($this->sources[$alias]);
    }

    public function get(string $alias): SelectionSourceInterface
    {
        if (!isset($this->sources[$alias])) {
            throw new \InvalidArgumentException(
                sprintf('Unknown Nebula selection source "%s".', $alias)
            );
        }

        return $this->sources[$alias];
    }
}
