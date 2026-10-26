<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Generator\Xml;

use Nebula\CrudGenerator\Model\Generator\GeneratedFile;
use Nebula\CrudGenerator\Model\Plan\CrudPlan;

class AclXmlBuilder extends AbstractXmlBuilder
{
    public function build(CrudPlan $plan): GeneratedFile
    {
        $dom = $this->document();
        $config = $dom->createElement('config');
        $config->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $config->setAttribute('xsi:noNamespaceSchemaLocation', 'urn:magento:framework:Acl/etc/acl.xsd');

        $acl = $dom->createElement('acl');
        $resources = $dom->createElement('resources');
        $admin = $dom->createElement('resource');
        $admin->setAttribute('id', 'Magento_Backend::admin');

        $res = $dom->createElement('resource');
        $res->setAttribute('id', $plan->aclResource);
        $res->setAttribute('title', $plan->menuTitle);
        $admin->appendChild($res);
        $resources->appendChild($admin);
        $acl->appendChild($resources);
        $config->appendChild($acl);
        $dom->appendChild($config);
        return $this->toFile($dom, 'etc/acl.xml');
    }
}
