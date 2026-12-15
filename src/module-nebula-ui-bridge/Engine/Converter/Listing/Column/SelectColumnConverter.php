<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing\Column;

use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;
use Nebula\UiBridge\Engine\OptionSourceExtractor;

class SelectColumnConverter extends AbstractColumnConverter
{
    public function __construct(
        private readonly OptionSourceExtractor $optionSourceExtractor
    ) {
    }

    protected function matchesDataType(NodeContext $node): bool
    {
        $cfg = $node->config;
        if ($node->componentType === 'column.select') {
            return true;
        }
        return ($cfg['component'] ?? '') === 'Magento_Ui/js/grid/columns/select'
            && !empty($cfg['options']);
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $col = $this->baseColumn($node, 'select');
        $col['filterOptions'] = $this->flattenOptions($node->config);

        $fqcn = $this->optionSourceExtractor->lookup($ctx->componentName, $node->name);
        if ($fqcn !== null) {
            $col['filterOptionsSource'] = $fqcn;
        }

        return new NodeResult($col);
    }
}
