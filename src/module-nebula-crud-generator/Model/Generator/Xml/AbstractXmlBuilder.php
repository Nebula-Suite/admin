<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Generator\Xml;

use Nebula\CrudGenerator\Model\Generator\GeneratedFile;

abstract class AbstractXmlBuilder
{
    protected function document(): \DOMDocument
    {
        $dom = new \DOMDocument('1.0');
        $dom->encoding = 'UTF-8';
        $dom->formatOutput = true;
        $dom->preserveWhiteSpace = false;
        return $dom;
    }

    protected function toFile(\DOMDocument $dom, string $path): GeneratedFile
    {
        return new GeneratedFile($path, $dom->saveXML(), 'xml');
    }
}
