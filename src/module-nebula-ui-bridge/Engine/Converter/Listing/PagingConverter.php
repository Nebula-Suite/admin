<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class PagingConverter implements NodeConverterInterface
{
    public function supports(NodeContext $node): bool
    {
        return $node->componentType === 'paging';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $opts = $node->config['options'] ?? $node->config;
        $default = (int) ($opts['default'] ?? 20);
        $sizesRaw = $opts['pageSizes'] ?? '10,20,50,100';
        $sizes = is_array($sizesRaw) ? array_map('intval', $sizesRaw) : array_map('intval', explode(',', (string) $sizesRaw));
        return new NodeResult([
            'default' => $default,
            'pageSizes' => $sizes,
        ]);
    }
}
