<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\ListingButtonExtractor;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class ListingRootConverter implements NodeConverterInterface
{
    public function __construct(
        private readonly ListingButtonExtractor $listingButtonExtractor
    ) {
    }

    public function supports(NodeContext $node): bool
    {
        return $node->componentType === 'listing';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $children = $ctx->convertChildren($node);

        $definition = [
            'id' => $node->name,
            'acl' => $node->config['acl'] ?? null,
            'dataSource' => $children[$this->findChildKeyByType($node, 'dataSource')] ?? [],
            'settings' => [
                'pageSize' => 20,
                'pageSizes' => [10, 20, 50, 100],
            ],
            'columns' => $children[$this->findChildKeyByType($node, 'columns')] ?? [],
        ];

        $listingTopKey = $this->findChildKeyByType($node, 'listing_top')
            ?: $this->findChildKeyByType($node, 'container');
        $listingTop = $children[$listingTopKey] ?? [];

        if (isset($listingTop['massActions'])) {
            $definition['settings']['massActions'] = $listingTop['massActions'];
        }
        if (isset($listingTop['filters'])) {
            $definition['filters'] = $listingTop['filters'];
        }
        if (isset($listingTop['paging']['default'])) {
            $definition['settings']['pageSize'] = (int) $listingTop['paging']['default'];
        }

        // Header buttons declared in <settings><buttons><button>…</button></buttons>
        // — emit the 'add' button as Nebula's settings.addButton (matches the
        // existing add-button.phtml shape: {label, url}). Other named buttons
        // are folded into the same node under settings.headerButtons keyed by
        // name so a future template can render them.
        $buttons = $this->listingButtonExtractor->lookup($ctx->componentName);
        if (isset($buttons['add'])) {
            $definition['settings']['addButton'] = [
                'label' => $buttons['add']['label'],
                'url'   => $buttons['add']['url'],
            ];
        }
        $extra = array_diff_key($buttons, ['add' => 1]);
        if ($extra !== []) {
            $definition['settings']['headerButtons'] = $extra;
        }

        if ($definition['acl'] === null) {
            unset($definition['acl']);
        }

        return new NodeResult($definition);
    }

    private function findChildKeyByType(NodeContext $node, string $type): string
    {
        foreach ($node->children as $name => $child) {
            if (($child['componentType'] ?? '') === $type) {
                return $name;
            }
        }
        return '';
    }
}
