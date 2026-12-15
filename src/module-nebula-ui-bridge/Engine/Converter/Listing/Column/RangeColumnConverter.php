<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing\Column;

use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class RangeColumnConverter extends AbstractColumnConverter
{
    protected function matchesDataType(NodeContext $node): bool
    {
        $filter = $node->config['filter'] ?? '';
        if (is_array($filter)) {
            $filter = $filter['filterType'] ?? '';
        }
        return in_array($filter, ['textRange', 'priceRange', 'numberRange'], true);
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $col = $this->baseColumn($node, $node->config['dataType'] ?? 'text');
        $col['filter'] = 'range';
        return new NodeResult($col);
    }
}
