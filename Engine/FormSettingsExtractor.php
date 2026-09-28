<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine;

/**
 * Reads form-level settings from a UI Component XML — submitUrl, primaryFieldName,
 * requestFieldName, dataProvider class — directly from the raw XML so the bridge
 * doesn't depend on the assembled config tree to expose them.
 *
 * The Magento UI config tree may or may not surface these (varies by Magento
 * version and which config readers fire); reading raw XML is more reliable.
 *
 * Stateful, mirrors OptionSourceExtractor: dispatcher calls load() once per
 * component, FormRootConverter calls lookup() during conversion.
 *
 * Source XML shape:
 *   <dataSource name="…">
 *     <settings>
 *       <submitUrl path="vendor/module/save"/>
 *     </settings>
 *     <dataProvider class="Vendor\Module\Form\DataProvider" name="…">
 *       <settings>
 *         <primaryFieldName>entity_id</primaryFieldName>
 *         <requestFieldName>id</requestFieldName>
 *       </settings>
 *     </dataProvider>
 *   </dataSource>
 */
class FormSettingsExtractor
{
    /** @var array<string, array{submitUrl: ?string, primaryFieldName: ?string, requestFieldName: ?string, dataProviderClass: ?string}> */
    private array $loaded = [];

    /**
     * @param list<string> $sourceXmlPaths absolute paths
     */
    public function load(string $componentName, array $sourceXmlPaths): void
    {
        $merged = [
            'submitUrl' => null,
            'primaryFieldName' => null,
            'requestFieldName' => null,
            'dataProviderClass' => null,
        ];
        foreach ($sourceXmlPaths as $path) {
            foreach ($this->extractOne($path) as $key => $value) {
                if ($value !== null) {
                    $merged[$key] = $value;
                }
            }
        }
        $this->loaded[$componentName] = $merged;
    }

    /**
     * @return array{submitUrl: ?string, primaryFieldName: ?string, requestFieldName: ?string, dataProviderClass: ?string}
     */
    public function lookup(string $componentName): array
    {
        return $this->loaded[$componentName] ?? [
            'submitUrl' => null,
            'primaryFieldName' => null,
            'requestFieldName' => null,
            'dataProviderClass' => null,
        ];
    }

    /**
     * @return array{submitUrl: ?string, primaryFieldName: ?string, requestFieldName: ?string, dataProviderClass: ?string}
     */
    private function extractOne(string $path): array
    {
        $empty = [
            'submitUrl' => null,
            'primaryFieldName' => null,
            'requestFieldName' => null,
            'dataProviderClass' => null,
        ];

        if ($path === '' || !\is_file($path) || !\is_readable($path)) {
            return $empty;
        }

        $previous = \libxml_use_internal_errors(true);
        try {
            $xml = \simplexml_load_file($path);
        } catch (\Throwable) {
            \libxml_clear_errors();
            \libxml_use_internal_errors($previous);
            return $empty;
        }
        \libxml_clear_errors();
        \libxml_use_internal_errors($previous);

        if ($xml === false) {
            return $empty;
        }

        return [
            'submitUrl' => $this->firstAttr($xml, '//*[local-name()="dataSource"]/*[local-name()="settings"]/*[local-name()="submitUrl"]', 'path'),
            'primaryFieldName' => $this->firstText($xml, '//*[local-name()="dataSource"]//*[local-name()="dataProvider"]//*[local-name()="primaryFieldName"]'),
            'requestFieldName' => $this->firstText($xml, '//*[local-name()="dataSource"]//*[local-name()="dataProvider"]//*[local-name()="requestFieldName"]'),
            'dataProviderClass' => $this->firstAttr($xml, '//*[local-name()="dataSource"]//*[local-name()="dataProvider"]', 'class'),
        ];
    }

    private function firstAttr(\SimpleXMLElement $xml, string $xpath, string $attr): ?string
    {
        foreach ($xml->xpath($xpath) ?: [] as $node) {
            $value = isset($node[$attr]) ? \trim((string) $node[$attr]) : '';
            if ($value !== '') {
                return $value;
            }
        }
        return null;
    }

    private function firstText(\SimpleXMLElement $xml, string $xpath): ?string
    {
        foreach ($xml->xpath($xpath) ?: [] as $node) {
            $value = \trim((string) $node);
            if ($value !== '') {
                return $value;
            }
        }
        return null;
    }
}
