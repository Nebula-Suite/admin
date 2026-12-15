<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Validation;

use Nebula\CrudGenerator\Model\Generator\GeneratedFile;

class XmlXsdValidator
{
    /** @var callable|null maps a urn schema location string to a local xsd path */
    private $urnResolver;

    public function __construct(?callable $urnResolver = null)
    {
        $this->urnResolver = $urnResolver;
    }

    /**
     * @param GeneratedFile[] $files
     */
    public function validate(array $files): ValidationResult
    {
        $result = new ValidationResult();

        // Magento's own XSDs (e.g. ObjectManager/etc/config.xsd,
        // View/Layout/etc/page_configuration.xsd) use <xs:include>/<xs:redefine>
        // to pull in other urn-addressed schemas. libxml cannot resolve a
        // "urn:..." schemaLocation on its own, so schemaValidate() silently
        // fails to load those nested schemas unless a custom external entity
        // loader is registered that routes through the same urnResolver. Without
        // this, every file whose XSD uses nested includes would falsely fail
        // XSD validation.
        //
        // libxml_set_external_entity_loader() returns a plain bool (success),
        // not the previous loader, so the previous loader is captured via
        // libxml_get_external_entity_loader() (PHP 8.3+) when available; on
        // 8.1/8.2 it is reset to the library default (null) afterwards, which
        // is safe here since nothing else in this single-purpose validation
        // pass is expected to have installed a custom loader beforehand.
        $hasResolver = $this->urnResolver !== null;
        $previousLoader = ($hasResolver && function_exists('libxml_get_external_entity_loader'))
            ? libxml_get_external_entity_loader()
            : null;
        if ($hasResolver) {
            libxml_set_external_entity_loader($this->entityLoader());
        }

        try {
            foreach ($files as $file) {
                if (!$file->isXml()) {
                    continue;
                }
                $previous = libxml_use_internal_errors(true);
                libxml_clear_errors();
                $dom = new \DOMDocument();
                if (!$dom->loadXML($file->contents)) {
                    $result->addIssue($file->relativePath, 'Malformed XML: ' . $this->firstError());
                    libxml_use_internal_errors($previous);
                    continue;
                }
                $xsd = $this->resolveXsd($dom);
                if ($xsd !== null && !$dom->schemaValidate($xsd)) {
                    $result->addIssue($file->relativePath, 'XSD validation failed: ' . $this->firstError());
                }
                libxml_use_internal_errors($previous);
            }
        } finally {
            if ($hasResolver) {
                libxml_set_external_entity_loader($previousLoader);
            }
        }

        return $result;
    }

    /**
     * Builds a libxml external entity loader that resolves nested "urn:..."
     * schema locations (encountered inside an XSD's own <xs:include>/<xs:redefine>)
     * through the same urnResolver used for the top-level schema, falling back to
     * plain filesystem resolution for anything else.
     */
    private function entityLoader(): callable
    {
        return function (?string $public, ?string $system, array $context) {
            if ($system !== null && str_starts_with($system, 'urn:')) {
                $resolved = ($this->urnResolver)($system);
                if (is_string($resolved) && is_readable($resolved)) {
                    return fopen($resolved, 'r');
                }
            }
            if ($system !== null && is_readable($system)) {
                return fopen($system, 'r');
            }
            return null;
        };
    }

    private function resolveXsd(\DOMDocument $dom): ?string
    {
        if ($this->urnResolver === null) {
            return null;
        }
        $location = $dom->documentElement?->getAttributeNS(
            'http://www.w3.org/2001/XMLSchema-instance',
            'noNamespaceSchemaLocation'
        );
        if ($location === null || $location === '') {
            return null;
        }
        $resolved = ($this->urnResolver)($location);
        return is_string($resolved) && is_readable($resolved) ? $resolved : null;
    }

    private function firstError(): string
    {
        $errors = libxml_get_errors();
        libxml_clear_errors();
        return $errors === [] ? 'unknown error' : trim($errors[0]->message);
    }
}
