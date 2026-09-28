<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing\Column;

use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class HtmlColumnConverter extends AbstractColumnConverter
{
    protected function matchesDataType(NodeContext $node): bool
    {
        $bodyTmpl = $node->config['bodyTmpl'] ?? '';
        return str_contains($bodyTmpl, 'cells/html') || str_contains($bodyTmpl, '/html');
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $col = $this->baseColumn($node, 'html');
        return new NodeResult($col);
    }
}
