<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Generator\Xml;

use Nebula\CrudGenerator\Model\Generator\GeneratedFile;
use Nebula\CrudGenerator\Model\Plan\CrudPlan;

class MenuXmlBuilder extends AbstractXmlBuilder
{
    public function build(CrudPlan $plan): GeneratedFile
    {
        $dom = $this->document();
        $config = $dom->createElement('config');
        $config->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $config->setAttribute('xsi:noNamespaceSchemaLocation', 'urn:magento:module:Magento_Backend:etc/menu.xsd');

        $menu = $dom->createElement('menu');
        $add = $dom->createElement('add');
        $add->setAttribute('id', $plan->aclResource);
        $add->setAttribute('title', $plan->menuTitle);
        $add->setAttribute('module', $plan->module);
        $add->setAttribute('parent', $plan->menuParent);
        $add->setAttribute('sortOrder', (string) $plan->sortOrder);
        $add->setAttribute('action', $plan->route . '/' . $plan->entityUrlPath . '/index');
        $add->setAttribute('resource', $plan->aclResource);
        $menu->appendChild($add);
        $config->appendChild($menu);
        $dom->appendChild($config);
        return $this->toFile($dom, 'etc/adminhtml/menu.xml');
    }
}
