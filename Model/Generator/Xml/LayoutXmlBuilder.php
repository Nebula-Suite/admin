<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Generator\Xml;

use Nebula\CrudGenerator\Model\Generator\GeneratedFile;
use Nebula\CrudGenerator\Model\Plan\CrudPlan;

class LayoutXmlBuilder extends AbstractXmlBuilder
{
    public function buildIndex(CrudPlan $plan): GeneratedFile
    {
        $dom = $this->pageDocument();
        $block = $dom->createElement('block');
        $block->setAttribute('class', 'Nebula\\Grid\\Block\\Grid');
        $block->setAttribute('name', 'nebula.' . $plan->gridId);
        $arguments = $dom->createElement('arguments');
        $argument = $dom->createElement('argument', $plan->gridId);
        $argument->setAttribute('name', 'grid_id');
        $argument->setAttribute('xsi:type', 'string');
        $arguments->appendChild($argument);
        $block->appendChild($arguments);
        $this->appendToContent($dom, $block);
        return $this->toFile($dom, 'view/adminhtml/layout/' . $plan->route . '_' . $plan->entityUrlPath . '_index.xml');
    }

    public function buildEdit(CrudPlan $plan): GeneratedFile
    {
        $dom = $this->pageDocument();
        $block = $dom->createElement('block');
        $block->setAttribute('class', 'Nebula\\Form\\Block\\Form');
        $block->setAttribute('name', 'nebula.' . $plan->formId);
        $arguments = $dom->createElement('arguments');
        $argument = $dom->createElement('argument', $plan->formId);
        $argument->setAttribute('name', 'form_id');
        $argument->setAttribute('xsi:type', 'string');
        $arguments->appendChild($argument);
        $block->appendChild($arguments);
        $this->appendToContent($dom, $block);
        return $this->toFile($dom, 'view/adminhtml/layout/' . $plan->route . '_' . $plan->entityUrlPath . '_edit.xml');
    }

    private function pageDocument(): \DOMDocument
    {
        $dom = $this->document();
        $page = $dom->createElement('page');
        $page->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $page->setAttribute('xsi:noNamespaceSchemaLocation', 'urn:magento:framework:View/Layout/etc/page_configuration.xsd');
        $dom->appendChild($page);
        return $dom;
    }

    private function appendToContent(\DOMDocument $dom, \DOMElement $block): void
    {
        $page = $dom->documentElement;
        $body = $dom->createElement('body');
        $reference = $dom->createElement('referenceContainer');
        $reference->setAttribute('name', 'content');
        $reference->appendChild($block);
        $body->appendChild($reference);
        $page->appendChild($body);
    }
}
