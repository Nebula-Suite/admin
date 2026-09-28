<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing\Column;

use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;
use Nebula\UiBridge\Engine\OptionSourceExtractor;

class MultiselectColumnConverter extends AbstractColumnConverter
{
    public function __construct(
        private readonly OptionSourceExtractor $optionSourceExtractor
    ) {
    }

    protected function matchesDataType(NodeContext $node): bool
    {
        return ($node->config['component'] ?? '') === 'Magento_Ui/js/grid/columns/multiselect';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $col = $this->baseColumn($node, 'multiselect');
        $col['filterOptions'] = $this->flattenOptions($node->config);

        $fqcn = $this->optionSourceExtractor->lookup($ctx->componentName, $node->name);
        if ($fqcn !== null) {
            $col['filterOptionsSource'] = $fqcn;
        }

        return new NodeResult($col);
    }
}
