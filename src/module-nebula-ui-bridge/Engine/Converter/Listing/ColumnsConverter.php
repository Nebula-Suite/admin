<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class ColumnsConverter implements NodeConverterInterface
{
    public function supports(NodeContext $node): bool
    {
        return $node->componentType === 'columns';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $columns = [];
        $position = 10;
        foreach ($ctx->convertChildren($node) as $name => $col) {
            if (!is_array($col)) {
                continue;
            }
            if (!isset($col['position'])) {
                $col['position'] = $position;
                $position += 10;
            }
            $columns[$name] = $col;
        }
        return new NodeResult($columns);
    }
}
