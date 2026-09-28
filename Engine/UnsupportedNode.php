<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine;

final class UnsupportedNode
{
    public function __construct(
        public readonly string $componentType,
        public readonly string $componentClass,
        public readonly string $path,
        public readonly string $reason
    ) {
    }

    public function toMarkerNode(): array
    {
        return [
            'type' => 'unsupported_node',
            'renderer' => 'snippet.unsupported_ui_node',
            'data' => [
                'componentType' => $this->componentType,
                'componentClass' => $this->componentClass,
                'path' => $this->path,
                'reason' => $this->reason,
            ],
        ];
    }
}
