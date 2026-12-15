<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Generator\Xml;

use Nebula\CrudGenerator\Model\Generator\GeneratedFile;
use Nebula\CrudGenerator\Model\Plan\CrudPlan;

class DiXmlBuilder extends AbstractXmlBuilder
{
    public function build(CrudPlan $plan): GeneratedFile
    {
        $dom = $this->document();
        $config = $dom->createElement('config');
        $config->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $config->setAttribute('xsi:noNamespaceSchemaLocation', 'urn:magento:framework:ObjectManager/etc/config.xsd');

        $prefs = [
            [$plan->dataInterface(), $plan->modelClass()],
            [$plan->repositoryInterface(), $plan->repositoryClass()],
            [$plan->searchResultsInterface(), 'Magento\\Framework\\Api\\SearchResults'],
        ];
        foreach ($prefs as [$for, $type]) {
            $pref = $dom->createElement('preference');
            $pref->setAttribute('for', $for);
            $pref->setAttribute('type', $type);
            $config->appendChild($pref);
        }

        $config->appendChild($this->registryBinding(
            $dom,
            'Nebula\\Grid\\Model\\Registry\\CollectionRegistry',
            $plan->collectionAlias(),
            $plan->collectionClass()
        ));
        $config->appendChild($this->registryBinding(
            $dom,
            'Nebula\\Component\\Model\\Registry\\DataProviderRegistry',
            $plan->formProviderAlias(),
            $plan->formDataProviderClass()
        ));

        $dom->appendChild($config);
        return $this->toFile($dom, 'etc/di.xml');
    }

    private function registryBinding(\DOMDocument $dom, string $typeName, string $itemName, string $itemValue): \DOMElement
    {
        $type = $dom->createElement('type');
        $type->setAttribute('name', $typeName);

        $arguments = $dom->createElement('arguments');
        $argument = $dom->createElement('argument');
        $argument->setAttribute('name', 'bindings');
        $argument->setAttribute('xsi:type', 'array');

        $item = $dom->createElement('item', $itemValue);
        $item->setAttribute('name', $itemName);
        $item->setAttribute('xsi:type', 'string');

        $argument->appendChild($item);
        $arguments->appendChild($argument);
        $type->appendChild($arguments);

        return $type;
    }
}
