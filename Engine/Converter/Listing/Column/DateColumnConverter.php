<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing\Column;

use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class DateColumnConverter extends AbstractColumnConverter
{
    protected function matchesDataType(NodeContext $node): bool
    {
        $cfg = $node->config;
        return ($cfg['dataType'] ?? '') === 'date'
            || ($cfg['component'] ?? '') === 'Magento_Ui/js/grid/columns/date';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $col = $this->baseColumn($node, 'date');
        $col['filter'] = 'date';
        if (isset($node->config['timezone'])) {
            $col['timezone'] = (bool) $node->config['timezone'];
        }
        return new NodeResult($col);
    }
}
