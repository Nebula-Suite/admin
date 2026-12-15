<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Model\Xml;

class UiComponentDocument
{
    public function __construct(
        private readonly string $filePath,
        private readonly \DOMDocument $domDocument,
        private readonly \DOMXPath $xpath
    ) {
    }

    public function getFilePath(): string
    {
        return $this->filePath;
    }

    public function getComponentName(): string
    {
        return pathinfo($this->filePath, PATHINFO_FILENAME);
    }

    public function getRootElement(): \DOMElement
    {
        return $this->domDocument->documentElement;
    }

    public function getRootName(): string
    {
        return $this->domDocument->documentElement?->localName ?? '';
    }

    public function getXPath(): \DOMXPath
    {
        return $this->xpath;
    }
}
