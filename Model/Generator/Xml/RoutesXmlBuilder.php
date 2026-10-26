<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Generator\Xml;

use Nebula\CrudGenerator\Model\Generator\GeneratedFile;
use Nebula\CrudGenerator\Model\Plan\CrudPlan;

class RoutesXmlBuilder extends AbstractXmlBuilder
{
    public function build(CrudPlan $plan): GeneratedFile
    {
        $dom = $this->document();
        $config = $dom->createElement('config');
        $config->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $config->setAttribute('xsi:noNamespaceSchemaLocation', 'urn:magento:framework:App/etc/routes.xsd');

        $router = $dom->createElement('router');
        $router->setAttribute('id', 'admin');
        $route = $dom->createElement('route');
        $route->setAttribute('id', $plan->route);
        $route->setAttribute('frontName', $plan->route);
        $moduleEl = $dom->createElement('module');
        $moduleEl->setAttribute('name', $plan->module);
        $route->appendChild($moduleEl);
        $router->appendChild($route);
        $config->appendChild($router);
        $dom->appendChild($config);
        return $this->toFile($dom, 'etc/adminhtml/routes.xml');
    }
}
