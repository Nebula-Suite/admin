<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine;

class ConverterEngine
{
    public const ENGINE_VERSION = '1.1.0';

    public function __construct(
        private readonly ConverterRegistry $registry
    ) {
    }

    /**
     * @param array<string, mixed> $assembled
     * @param string $componentName
     * @param string $rootType
     * @return \Nebula\UiBridge\Engine\TransformResult
     */
    public function transform(array $assembled, string $componentName, string $rootType): TransformResult
    {
        $ctx = new ConverterContext($this->registry, $rootType, $componentName);
        $rootNode = new NodeContext(
            $assembled['componentType'] ?? $rootType,
            $assembled['componentClass'] ?? '',
            $componentName,
            $assembled['config'] ?? [],
            $assembled['children'] ?? [],
            $componentName
        );
        $result = $ctx->convertNode($rootNode);
        return new TransformResult($result->output, $ctx->markers());
    }
}
