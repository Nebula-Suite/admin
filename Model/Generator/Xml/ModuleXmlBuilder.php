<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Generator\Xml;

use Nebula\CrudGenerator\Model\Generator\GeneratedFile;
use Nebula\CrudGenerator\Model\Plan\CrudPlan;

class ModuleXmlBuilder extends AbstractXmlBuilder
{
    /**
     * Nebula modules that generated modules structurally depend on: their
     * interfaces are `implements`-ed, their di.xml registries are populated,
     * and their layout blocks are referenced in the generated layout XML.
     */
    private const NEBULA_DEPENDENCIES = [
        'Nebula_Component',
        'Nebula_Grid',
        'Nebula_Form',
        // The store-view option source (nebula.store.view, used for store_id FK
        // selects) is registered by NebulaTheme; declare the load-order dependency
        // so it resolves at render time instead of throwing UnknownAliasException.
        'Nebula_Theme',
    ];

    public function build(CrudPlan $plan): GeneratedFile
    {
        $dom = $this->document();
        $config = $dom->createElement('config');
        $config->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $config->setAttribute('xsi:noNamespaceSchemaLocation', 'urn:magento:framework:Module/etc/module.xsd');
        $module = $dom->createElement('module');
        $module->setAttribute('name', $plan->module);

        $sequence = $dom->createElement('sequence');
        foreach ($this->sequenceModules($plan) as $dependency) {
            $dependencyModule = $dom->createElement('module');
            $dependencyModule->setAttribute('name', $dependency);
            $sequence->appendChild($dependencyModule);
        }
        $module->appendChild($sequence);

        $config->appendChild($module);
        $dom->appendChild($config);
        return $this->toFile($dom, 'etc/module.xml');
    }

    /**
     * The three Nebula modules always come first, followed by the module
     * that owns the source table (if one was determined, it differs from
     * the module being generated, and it isn't already one of the Nebula
     * modules) so the generated module loads after the table's owner.
     *
     * @return string[]
     */
    private function sequenceModules(CrudPlan $plan): array
    {
        $modules = self::NEBULA_DEPENDENCIES;
        if (
            $plan->ownerModule !== null
            && $plan->ownerModule !== $plan->module
            && !in_array($plan->ownerModule, self::NEBULA_DEPENDENCIES, true)
        ) {
            $modules[] = $plan->ownerModule;
        }
        return $modules;
    }
}
