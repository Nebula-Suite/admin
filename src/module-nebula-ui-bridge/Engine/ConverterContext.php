<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine;

final class ConverterContext
{
    /** @var list<\Nebula\UiBridge\Engine\UnsupportedNode> */
    private array $markers = [];

    public function __construct(
        private readonly ConverterRegistry $registry,
        public readonly string $rootType,
        public readonly string $componentName = ''
    ) {
    }

    /**
     * Convert one node — either via a registered converter or as a marker.
     */
    public function convertNode(NodeContext $node): NodeResult
    {
        if ($this->rootType === 'form') {
            foreach (['imports', 'exports', 'links', 'listens', 'deps'] as $binding) {
                if (!empty($node->config[$binding])) {
                    $marker = new UnsupportedNode(
                        $node->componentType,
                        $node->componentClass,
                        $node->path,
                        'Dynamic ' . $binding . ' requires a dedicated converter.'
                    );
                    $this->markers[] = $marker;
                    return new NodeResult($marker->toMarkerNode(), [$marker]);
                }
            }
        }
        $converter = $this->registry->resolve($node);
        if ($converter === null) {
            if ($this->registry->isKnown($node)) {
                // Converter registered for this type but supports() rejected the node — silent noop.
                return new NodeResult([]);
            }
            $marker = new UnsupportedNode(
                $node->componentType,
                $node->componentClass,
                $node->path,
                'No converter registered for type "' . $node->componentType . '"'
            );
            $this->markers[] = $marker;
            return new NodeResult($marker->toMarkerNode(), [$marker]);
        }
        $result = $converter->convert($node, $this);
        foreach ($result->markers as $m) {
            $this->markers[] = $m;
        }
        return $result;
    }

    /**
     * Convert all children of a node, returning their outputs keyed by name.
     *
     * @return array<string, mixed>
     */
    public function convertChildren(NodeContext $parent): array
    {
        $out = [];
        foreach ($parent->children as $childName => $child) {
            $config = $child['config'] ?? [];
            if (
                $this->rootType === 'form' && $parent->componentType === 'fieldset'
                && !empty($parent->config['dataScope'])
            ) {
                $config['dataScope'] = $parent->config['dataScope'] . '.' . ($config['dataScope'] ?? $childName);
            }
            if (($parent->config['disabled'] ?? false) === true) {
                $config['disabled'] = true;
            }
            if (($parent->config['visible'] ?? true) === false) {
                $config['visible'] = false;
            }
            $childNode = new NodeContext(
                $child['componentType'] ?? '',
                $child['componentClass'] ?? '',
                $childName,
                $config,
                $child['children'] ?? [],
                $parent->childPath($childName)
            );
            $out[$childName] = $this->convertNode($childNode)->output;
        }
        return $out;
    }

    /** @return list<\Nebula\UiBridge\Engine\UnsupportedNode> */
    public function markers(): array
    {
        return $this->markers;
    }
}
