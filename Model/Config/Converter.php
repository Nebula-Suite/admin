<?php

declare(strict_types=1);

namespace Nebula\Roles\Model\Config;

use DOMDocument;
use DOMElement;
use Magento\Framework\Config\ConverterInterface;

/**
 * Turns a merged roles.xml DOM into the array the registry reads.
 *
 * Shape, per template id:
 *   ['id', 'label', 'description', 'sortOrder', 'version', 'grants' => string[]]
 *
 * Grants are de-duplicated here rather than downstream. Merging is per-file, so
 * two modules can each add `Magento_Sales::sales` to the same template quite
 * reasonably, and the registry should never have to care.
 */
class Converter implements ConverterInterface
{
    /**
     * @param DOMDocument $source
     * @return array<string, array<string, mixed>>
     */
    public function convert($source): array
    {
        $templates = [];

        foreach ($source->getElementsByTagName('template') as $templateNode) {
            if (!$templateNode instanceof DOMElement) {
                continue;
            }

            $id = trim($templateNode->getAttribute('id'));
            if ($id === '') {
                continue;
            }

            $templates[$id] = [
                'id' => $id,
                'label' => $templateNode->getAttribute('label'),
                'description' => $templateNode->getAttribute('description'),
                'sortOrder' => (int) ($templateNode->getAttribute('sortOrder') ?: 0),
                'version' => (int) ($templateNode->getAttribute('version') ?: 1),
                'grants' => $this->grantsOf($templateNode),
            ];
        }

        uasort($templates, static fn (array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);

        return $templates;
    }

    /**
     * @return array<int, array{resource: string, subtree: bool, except: array<int, string>}>
     */
    private function grantsOf(DOMElement $templateNode): array
    {
        $grants = [];
        $seen = [];

        foreach ($templateNode->getElementsByTagName('grant') as $grantNode) {
            if (!$grantNode instanceof DOMElement) {
                continue;
            }

            $resource = trim($grantNode->getAttribute('resource'));
            if ($resource === '' || isset($seen[$resource])) {
                continue;
            }
            $seen[$resource] = true;

            $grants[] = [
                'resource' => $resource,
                'subtree' => filter_var($grantNode->getAttribute('subtree'), FILTER_VALIDATE_BOOL),
                'except' => $this->exceptionsOf($grantNode),
            ];
        }

        return $grants;
    }

    /**
     * `except` nodes belonging to this grant, not to a nested one.
     *
     * getElementsByTagName is recursive and `grant` cannot nest today, but
     * reading the direct children keeps that true by construction rather than by
     * assumption.
     *
     * @return array<int, string>
     */
    private function exceptionsOf(DOMElement $grantNode): array
    {
        $except = [];

        foreach ($grantNode->childNodes as $child) {
            if (!$child instanceof DOMElement || $child->localName !== 'except') {
                continue;
            }

            $resource = trim($child->getAttribute('resource'));
            if ($resource !== '') {
                $except[] = $resource;
            }
        }

        return array_values(array_unique($except));
    }
}
