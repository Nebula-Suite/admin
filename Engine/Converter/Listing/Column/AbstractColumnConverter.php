<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing\Column;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\NodeContext;

abstract class AbstractColumnConverter implements NodeConverterInterface
{
    /**
     * Magento's own column classes, which compute nothing a cell needs.
     *
     * @var list<string>
     */
    public const GENERIC_COLUMN_CLASSES = [
        'Magento\\Ui\\Component\\Listing\\Columns\\Column',
        'Magento\\Ui\\Component\\Listing\\Columns\\Action',
    ];

    public function supports(NodeContext $node): bool
    {
        return $this->isColumnType($node) && $this->matchesDataType($node);
    }

    protected function isColumnType(NodeContext $node): bool
    {
        return $node->componentType === 'column'
            || str_starts_with($node->componentType, 'column.');
    }

    abstract protected function matchesDataType(NodeContext $node): bool;

    /** @return array<string, mixed> */
    protected function baseColumn(NodeContext $node, string $type): array
    {
        $cfg = $node->config;
        $col = [
            'label' => $cfg['label'] ?? $node->name,
            'type' => $type,
            'sortable' => isset($cfg['sortable']) ? (bool) $cfg['sortable'] : true,
        ];
        if (isset($cfg['filter'])) {
            $col['filter'] = is_array($cfg['filter']) ? ($cfg['filter']['filterType'] ?? 'text') : (string) $cfg['filter'];
        }
        // Nebula's search box runs a LIKE over every column marked searchable and ignores the
        // rest. Text columns the source filters as text are the ones a typed word can match; a
        // select, a range or a date column holds a stored value the admin never reads.
        if ($type === 'text' && ($col['filter'] ?? null) === 'text') {
            $col['searchable'] = true;
        }
        // A column class that builds its own cell in PHP: Magento's Store column turns store ids
        // into store names, StatusText a status id into its label, Address an address array into
        // lines. The bridge has no equivalent, so without this the cell printed the stored value.
        // Only the text and html fallbacks are handed over; a column already mapped onto a Nebula
        // type keeps it, along with the filtering and formatting that type brings.
        $magentoClass = $this->computedColumnClass($node);
        if ($magentoClass !== null && in_array($type, ['text', 'html'], true)) {
            $col['type'] = 'magento_column';
            $col['_magentoColumnClass'] = $magentoClass;
            if (isset($cfg['indexField'])) {
                $col['_indexField'] = (string) $cfg['indexField'];
            }
            // What the cell shows is computed, so it is not what the database holds under this key.
            unset($col['searchable']);
        }

        if (isset($cfg['sortOrder'])) {
            $col['position'] = (int) $cfg['sortOrder'];
        }
        if (isset($cfg['visible']) && $cfg['visible'] === false) {
            $col['visible'] = false;
        }
        return $col;
    }

    /**
     * The column's own class when it is a module's, rather than one of Magento's generic ones.
     *
     * @param \Nebula\UiBridge\Engine\NodeContext $node
     * @return string|null
     */
    protected function computedColumnClass(NodeContext $node): ?string
    {
        $class = $node->componentClass;
        if ($class === '' || in_array($class, self::GENERIC_COLUMN_CLASSES, true)) {
            return null;
        }

        return $class;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<int|string, string> Nebula grid filters use value => label maps.
     */
    protected function flattenOptions(array $config): array
    {
        $opts = $config['options'] ?? [];
        $out = [];
        foreach ($opts as $opt) {
            if (!is_array($opt) || !array_key_exists('value', $opt)) {
                continue;
            }
            if (is_array($opt['value'])) {
                $out = array_replace($out, $this->flattenOptions(['options' => $opt['value']]));
            } elseif (isset($opt['label']) && (is_scalar($opt['label']) || $opt['label'] instanceof \Stringable)) {
                $out[(string) $opt['value']] = (string) $opt['label'];
            }
        }
        return $out;
    }
}
