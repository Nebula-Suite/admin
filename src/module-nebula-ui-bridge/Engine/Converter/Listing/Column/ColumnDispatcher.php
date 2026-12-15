<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing\Column;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;
use Nebula\UiBridge\Engine\UnsupportedNode;

class ColumnDispatcher implements NodeConverterInterface
{
    /** @param list<\Nebula\UiBridge\Api\NodeConverterInterface> $candidates Ordered most-specific first */
    public function __construct(
        private readonly array $candidates
    ) {
    }

    public function supports(NodeContext $node): bool
    {
        return $node->componentType === 'column'
            || str_starts_with($node->componentType, 'column.');
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        foreach ($this->candidates as $candidate) {
            if ($candidate->supports($node)) {
                return $candidate->convert($node, $ctx);
            }
        }
        $marker = new UnsupportedNode(
            'column',
            $node->componentClass,
            $node->path,
            'No column converter matched (component=' . ($node->config['component'] ?? '?') . ')'
        );
        return new NodeResult($marker->toMarkerNode(), [$marker]);
    }
}
