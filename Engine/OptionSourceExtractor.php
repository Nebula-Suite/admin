<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine;

/**
 * Walks one or more UI Component XML source paths and extracts option-source
 * FQCN references for columns and form fields.
 *
 * Three input patterns are recognised (Slice 1 — V2 design §3.3):
 *
 *   1. `<column name="X" class="FQCN"/>` or `<field name="X" class="FQCN"/>`
 *      — only when the FQCN ends with `\Options`. Plain column classes such as
 *      `\Magento\Ui\Component\Listing\Columns\Date` are intentionally skipped.
 *   2. Nested `<item name="options" xsi:type="object">FQCN</item>` under a
 *      column or field element.
 *   3. Nested `<item name="optionsSource" xsi:type="object">FQCN</item>` (rarer,
 *      seen on form fields).
 *
 * The extractor is stateful: callers `load()` a component name with its source
 * paths once per request, then `lookup()` per column/field. Use `extract()` for
 * one-shot stateless extraction (used by tests and direct callers).
 *
 * The Magento UI config layer would normally instantiate option-source classes
 * and pre-fill the assembled config tree. The bridge runs components under
 * `\Nebula\UiBridge\Plugin\DataProviderSuppressor`, leaving those
 * arrays empty. This extractor recovers the FQCNs from raw XML so converters
 * can emit `filterOptionsSource: "FQCN"` and let
 * `\Nebula\Component\Model\OptionSourceResolver` resolve at render time.
 */
class OptionSourceExtractor
{
    /** @var array<string, array<string, string>> componentName => (fieldName => FQCN) */
    private array $loaded = [];

    /**
     * Read every path in $sourceXmlPaths, return a merged
     * fieldName => FQCN map. Later paths win on collision.
     *
     * @param list<string> $sourceXmlPaths
     * @return array<string, string>
     */
    public function extract(array $sourceXmlPaths): array
    {
        $merged = [];
        foreach ($sourceXmlPaths as $path) {
            foreach ($this->extractOne($path) as $name => $fqcn) {
                $merged[$name] = $fqcn;
            }
        }
        return $merged;
    }

    /**
     * Memoise an FQCN map for a component, keyed by name. Subsequent
     * `lookup()` calls hit the in-memory cache.
     *
     * @param list<string> $sourceXmlPaths
     */
    public function load(string $componentName, array $sourceXmlPaths): void
    {
        $this->loaded[$componentName] = $this->extract($sourceXmlPaths);
    }

    /**
     * Return the FQCN for a column/field on a previously-loaded component, or
     * null when the component was never loaded or the field has no source.
     */
    public function lookup(string $componentName, string $fieldName): ?string
    {
        return $this->loaded[$componentName][$fieldName] ?? null;
    }

    /**
     * Walk a single XML file. Returns an empty array if the file is missing
     * or unparseable; the bridge is best-effort, parse errors must not abort
     * the transform.
     *
     * @return array<string, string>
     */
    private function extractOne(string $path): array
    {
        if ($path === '' || !\is_file($path) || !\is_readable($path)) {
            return [];
        }

        $previous = \libxml_use_internal_errors(true);
        try {
            $xml = \simplexml_load_file($path);
        } catch (\Throwable) {
            \libxml_clear_errors();
            \libxml_use_internal_errors($previous);
            return [];
        }
        \libxml_clear_errors();
        \libxml_use_internal_errors($previous);

        if ($xml === false) {
            return [];
        }

        $map = [];
        $this->walk($xml, $map);
        return $map;
    }

    /**
     * Recursive walk. We look for any element named `column` or `field`
     * carrying a `name` attribute, then check the three patterns above.
     *
     * @param array<string, string> $map
     */
    private function walk(\SimpleXMLElement $node, array &$map): void
    {
        $tag = $node->getName();

        if (($tag === 'column' || $tag === 'field') && isset($node['name'])) {
            $fieldName = (string) $node['name'];
            if ($fieldName !== '') {
                $fqcn = $this->detectFqcn($node);
                if ($fqcn !== null) {
                    $map[$fieldName] = $fqcn;
                }
            }
        }

        foreach ($node->children() as $child) {
            $this->walk($child, $map);
        }
    }

    /**
     * Apply the four detection patterns. First match wins.
     */
    private function detectFqcn(\SimpleXMLElement $columnOrField): ?string
    {
        // Pattern 1: class="..." attribute, only if it ends with \Options.
        if (isset($columnOrField['class'])) {
            $class = (string) $columnOrField['class'];
            if ($class !== '' && \str_ends_with($class, '\\Options')) {
                return $class;
            }
        }

        // Patterns 2 & 3: nested <item name="options"|"optionsSource" xsi:type="object">FQCN</item>
        // Search anywhere underneath the element — Magento config nests these inside
        // <argument name="data"><item name="config"><item ...>.
        $xsi = 'http://www.w3.org/2001/XMLSchema-instance';
        foreach ($columnOrField->xpath('.//*[local-name()="item"]') ?: [] as $item) {
            $itemName = isset($item['name']) ? (string) $item['name'] : '';
            if ($itemName !== 'options' && $itemName !== 'optionsSource') {
                continue;
            }
            $type = (string) ($item->attributes($xsi)->type ?? '');
            if ($type !== 'object') {
                continue;
            }
            $value = \trim((string) $item);
            if ($value !== '') {
                return $value;
            }
        }

        // Pattern 4: modern element-based per-formElement source-model declaration:
        //   <formElements>
        //     <select|multiselect>
        //       <settings>
        //         <options class="Vendor\Module\Model\Source\X"/>
        //       </settings>
        //     </select|multiselect>
        //   </formElements>
        // This is the most common form-field options pattern in modern mage-os
        // modules (multiblog, several catalog forms, customer attribute selects).
        // Pattern 5: the source declared straight on the element's own settings:
        //   <column name="instance_id"><settings><options class="Vendor\Module\Model\Source\X"/>
        // This is how mage-os declares listing column sources and plain form-field sources, and
        // what Qoliber Multiblog uses throughout. Checked before pattern 4 because it is the
        // element's own declaration rather than one nested per form element.
        foreach ($columnOrField->xpath('./*[local-name()="settings"]/*[local-name()="options"]') ?: [] as $optionsNode) {
            if (isset($optionsNode['class'])) {
                $class = \trim((string) $optionsNode['class']);
                if ($class !== '') {
                    return $class;
                }
            }
        }

        foreach ($columnOrField->xpath('.//*[local-name()="formElements"]/*/*[local-name()="settings"]/*[local-name()="options"]') ?: [] as $optionsNode) {
            if (isset($optionsNode['class'])) {
                $class = \trim((string) $optionsNode['class']);
                if ($class !== '') {
                    return $class;
                }
            }
        }

        return null;
    }
}
