<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing\Column;

use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class BooleanColumnConverter extends AbstractColumnConverter
{
    protected function matchesDataType(NodeContext $node): bool
    {
        $cfg = $node->config;
        if (
            ($cfg['component'] ?? '') === 'Magento_Ui/js/grid/columns/select'
            && count($cfg['options'] ?? []) === 2
        ) {
            return true;
        }
        $vals = array_column($cfg['options'] ?? [], 'value');
        return count($vals) === 2 && array_diff($vals, [0, 1, '0', '1']) === [];
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $col = $this->baseColumn($node, 'boolean');
        $col['filterOptions'] = $this->flattenOptions($node->config);
        return new NodeResult($col);
    }
}
