<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing\Column;

use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class ThumbnailColumnConverter extends AbstractColumnConverter
{
    protected function matchesDataType(NodeContext $node): bool
    {
        $component = $node->config['component'] ?? '';
        return str_contains($component, 'thumbnail');
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $col = $this->baseColumn($node, 'thumbnail');
        return new NodeResult($col);
    }
}
