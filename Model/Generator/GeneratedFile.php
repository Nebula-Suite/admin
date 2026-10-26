<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Generator;

class GeneratedFile
{
    public function __construct(
        public readonly string $relativePath,
        public readonly string $contents,
        public readonly string $kind,
    ) {
    }

    public function isPhp(): bool
    {
        return $this->kind === 'php';
    }

    public function isJson(): bool
    {
        return $this->kind === 'json';
    }

    public function isXml(): bool
    {
        return $this->kind === 'xml';
    }
}
