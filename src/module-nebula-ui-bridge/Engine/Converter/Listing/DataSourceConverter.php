<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\CollectionFqcnResolver;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class DataSourceConverter implements NodeConverterInterface
{
    public function __construct(
        private readonly ?CollectionFqcnResolver $collectionResolver = null
    ) {
    }

    public function supports(NodeContext $node): bool
    {
        return $node->componentType === 'dataSource';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $cfg = $node->config['data']['config'] ?? $node->config;
        $collection = $cfg['collection'] ?? null;

        // Generic Magento UI DataProviders don't carry the collection FQCN in
        // XML — it's wired via di.xml on `…\DataProvider\CollectionFactory`.
        // Fall back to the resolver, which reads that compiled map.
        if ($collection === null && $this->collectionResolver !== null) {
            $collection = $this->collectionResolver->resolve($node->name);
        }

        if ($collection === null) {
            return new NodeResult([
                'provider' => 'bridge.grid.collection',
                'config' => [],
                '_warning' => 'No collection FQCN found on dataSource — DataProvider mapping incomplete.',
            ]);
        }

        return new NodeResult([
            'provider' => 'bridge.grid.collection',
            'config' => [
                'collection' => $collection,
            ],
        ]);
    }
}
