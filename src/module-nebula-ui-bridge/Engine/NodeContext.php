<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine;

final class NodeContext
{
    public function __construct(
        public readonly string $componentType,
        public readonly string $componentClass,
        public readonly string $name,
        public readonly array $config,
        public readonly array $children,
        public readonly string $path
    ) {
    }

    public function withConfig(array $config): self
    {
        return new self($this->componentType, $this->componentClass, $this->name, $config, $this->children, $this->path);
    }

    public function childPath(string $childName): string
    {
        return $this->path === '' ? $childName : $this->path . ' > ' . $childName;
    }
}
