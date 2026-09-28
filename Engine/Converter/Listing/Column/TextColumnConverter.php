<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing\Column;

use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class TextColumnConverter extends AbstractColumnConverter
{
    protected function matchesDataType(NodeContext $node): bool
    {
        $dataType = $node->config['dataType'] ?? 'text';
        return in_array($dataType, ['text', ''], true);
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        return new NodeResult($this->baseColumn($node, 'text'));
    }
}
