<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;
use Nebula\UiBridge\Engine\UnsupportedNode;

/**
 * Dispatches field nodes (componentType "field" / "form.*") to the most specific
 * field converter. Mirrors {@see \Nebula\UiBridge\Engine\Converter\Listing\Column\ColumnDispatcher}.
 *
 * Order matters: the candidate list must be ordered most-specific first, with
 * `InputFieldConverter` last as the catch-all for plain text/input fields.
 */
class FieldDispatcher implements NodeConverterInterface
{
    /** @param list<\Nebula\UiBridge\Api\NodeConverterInterface> $candidates */
    public function __construct(
        private readonly array $candidates
    ) {
    }

    public function supports(NodeContext $node): bool
    {
        return $node->componentType === 'field'
            || str_starts_with($node->componentType, 'form.');
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        foreach ($this->candidates as $candidate) {
            if ($candidate->supports($node)) {
                return $candidate->convert($node, $ctx);
            }
        }
        $marker = new UnsupportedNode(
            'field',
            $node->componentClass,
            $node->path,
            'No field converter matched (formElement=' . ($node->config['formElement'] ?? '?') . ')'
        );
        return new NodeResult($marker->toMarkerNode(), [$marker]);
    }
}
