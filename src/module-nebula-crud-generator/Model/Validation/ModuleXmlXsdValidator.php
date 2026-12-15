<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Validation;

use Magento\Framework\Config\Dom\UrnResolver;

/**
 * Production wiring for {@see XmlXsdValidator}.
 *
 * XmlXsdValidator itself keeps a plain optional-callable constructor (urnResolver)
 * so unit tests can construct it directly against a synthetic resolver/fixture
 * XSD. Magento's DI container cannot autowire a bare `callable` constructor
 * argument, so this subclass wraps the fully autowirable
 * Magento\Framework\Config\Dom\UrnResolver and hands the parent constructor a
 * closure that resolves real urn schema locations (e.g.
 * urn:magento:framework:Module/etc/module.xsd) to real xsd files on disk.
 * di.xml points the base class at this subclass via a <preference>, so any
 * autowired resolution of XmlXsdValidator (including inside ValidationPipeline)
 * performs real XSD validation in production instead of well-formedness-only
 * checks.
 */
class ModuleXmlXsdValidator extends XmlXsdValidator
{
    public function __construct(UrnResolver $urnResolver)
    {
        parent::__construct(static function (string $urn) use ($urnResolver): ?string {
            // getRealPath() throws when a urn cannot be resolved (e.g. an
            // unrecognized schema location); XmlXsdValidator's resolver contract
            // is to return null in that case rather than abort validation of the
            // remaining files.
            try {
                return $urnResolver->getRealPath($urn);
            } catch (\Throwable) {
                return null;
            }
        });
    }
}
