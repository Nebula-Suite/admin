<?php

declare(strict_types=1);

namespace Nebula\Grid\Model;

use Nebula\Component\Model\OptionSourceResolver;

/**
 * Builds the runtime column list from a grid definition.
 *
 * Responsibilities:
 *   - sort by `position`;
 *   - resolve each column's `filterOptionsSource` FQCN into a concrete
 *     `filterOptions` label map;
 *   - mark the maps that came from a source, so the filter template can tell a
 *     developer's string from a merchant's data.
 *
 * Extracted from {@see \Nebula\Grid\Block\Grid::getColumns()}.
 */
class ColumnLoader
{
    public function __construct(
        private readonly OptionSourceResolver $optionSourceResolver
    ) {
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, array<string, mixed>>
     */
    public function load(array $definition): array
    {
        $columns = $definition['columns'] ?? [];

        uasort($columns, static function (array $a, array $b): int {
            return ($a['position'] ?? 0) <=> ($b['position'] ?? 0);
        });

        foreach ($columns as &$col) {
            if (!empty($col['filterOptionsSource']) && empty($col['filterOptions'])) {
                $col['filterOptions'] = $this->optionSourceResolver->toLabelMap(
                    (string) $col['filterOptionsSource']
                );
                // Labels a definition writes are developer strings and belong
                // in the translation files. Labels a source returns are data:
                // category names, store names, widget types. Running __() over
                // a category called "Search" or "Default" rewrites merchant
                // data with whatever string happens to match, and the sources
                // that do need translating already did it themselves — the
                // review statuses arrive as phrases from the review helper.
                $col['filterOptionsTranslate'] = false;
            }
        }
        unset($col);

        return $columns;
    }
}
