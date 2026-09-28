<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class ListingTopConverter implements NodeConverterInterface
{
    public function supports(NodeContext $node): bool
    {
        return $node->componentType === 'listing_top'
            || ($node->componentType === 'container' && $node->name === 'listing_top');
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $children = $ctx->convertChildren($node);
        $out = [];
        foreach ($children as $name => $child) {
            if ($name === 'bookmarks' || $name === 'bookmark') {
                $out['bookmark'] = $child;
            } elseif ($name === 'paging' && is_array($child)) {
                $out['paging'] = $child;
            } elseif (in_array($name, ['filters', 'listing_filters'], true) && is_array($child)) {
                $out['filters'] = $child;
            } elseif ($name === 'listing_massaction' && is_array($child)) {
                $out['massActions'] = $child;
            }
        }
        return new NodeResult($out);
    }
}
