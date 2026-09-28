<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

/**
 * Empty converter for known Magento UI listing children that V1 deliberately
 * does not render (e.g. column.massaction selectionsColumn, keyword_search
 * fulltext field, columns_controls toolbar widget). Returns an empty array
 * so the parent's convertChildren() can drop it cleanly.
 */
class NoopConverter implements NodeConverterInterface
{
    public function supports(NodeContext $node): bool
    {
        return true;
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        return new NodeResult([]);
    }
}
