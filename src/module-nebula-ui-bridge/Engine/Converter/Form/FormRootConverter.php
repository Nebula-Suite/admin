<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\FormSettingsExtractor;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

/**
 * Root converter for `componentType === 'form'`.
 *
 * Walks the assembled config tree and emits the SimpleForm shape that
 * {@see \Nebula\Form\Block\Form} renders today:
 *
 *   {
 *     id,
 *     dataSource: { provider: "bridge_form", config: { dataProviderClass, primaryFieldName, requestFieldName } },
 *     settings: { saveUrl, backUrl, deleteUrl },
 *     fieldsets: { general: { fields: { ... } } }
 *   }
 *
 * EAV forms are handled by canonical Nebula JSON in `Nebula_Theme`;
 * the bridge stays out of the way for those (Step 1 of the dispatch chain).
 */
class FormRootConverter implements NodeConverterInterface
{
    public function __construct(
        private readonly FormSettingsExtractor $formSettingsExtractor
    ) {
    }

    public function supports(NodeContext $node): bool
    {
        return $node->componentType === 'form';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $cfg = $node->config;
        $children = $ctx->convertChildren($node);

        // Source-XML extracted form settings (submitUrl, primaryFieldName,
        // requestFieldName, dataProviderClass) — assembled config doesn't
        // reliably surface these; the dispatcher pre-loads them.
        $sourceSettings = $this->formSettingsExtractor->lookup($ctx->componentName);

        $dataSource = $this->extractDataSource($node, $sourceSettings);
        $settings = $this->extractSettings($cfg, $sourceSettings);

        // Collect fieldsets in the canonical Nebula shape: associative map
        // keyed by fieldset name. Each fieldset gets a position increment of
        // 10 in source order — visually stacked one row below the previous.
        // First fieldset opens by default; the rest stay closed (matches the
        // canonical Nebula convention; user can override per-module).
        $fieldsets = [];
        $position = 10;
        $first = true;
        $dsKey = $this->findChildKeyByType($node, 'dataSource');
        foreach ($children as $childName => $childOutput) {
            if (!is_array($childOutput) || $childOutput === []) {
                continue;
            }
            if ($childName === $dsKey) {
                continue;
            }
            // FieldsetConverter sets fields + a hidden _name; presence of
            // the 'fields' key is our marker for fieldset-shaped output.
            if (!isset($childOutput['fields']) || !is_array($childOutput['fields'])) {
                continue;
            }
            $fieldsetName = (string) ($childOutput['_name'] ?? $childName);
            unset($childOutput['_name']);
            if (!isset($childOutput['position'])) {
                $childOutput['position'] = $position;
            }
            $childOutput['open'] = $first;
            $fieldsets[$fieldsetName] = $childOutput;
            $position += 10;
            $first = false;
        }

        // If the source XML had no fieldsets, fold any direct fields into a
        // single 'general' fieldset so the form still renders.
        if ($fieldsets === []) {
            $generalFields = [];
            foreach ($children as $childName => $childOutput) {
                if (!is_array($childOutput) || $childOutput === []) {
                    continue;
                }
                if ($childName === $dsKey) {
                    continue;
                }
                $name = (string) ($childOutput['name'] ?? '');
                if ($name === '') {
                    continue;
                }
                unset($childOutput['name']);
                $generalFields[$name] = $childOutput;
            }
            if ($generalFields !== []) {
                $fieldsets['general'] = [
                    'label' => 'General',
                    'open' => true,
                    'position' => 10,
                    'fields' => $generalFields,
                ];
            }
        }

        $definition = [
            'id' => $node->name,
            'dataSource' => $dataSource,
            'settings' => $settings,
            'fieldsets' => $fieldsets,
        ];

        return new NodeResult($definition);
    }

    /**
     * @param array{submitUrl: ?string, primaryFieldName: ?string, requestFieldName: ?string, dataProviderClass: ?string} $sourceSettings
     * @return array{provider: string, config: array<string, mixed>}
     */
    private function extractDataSource(NodeContext $node, array $sourceSettings): array
    {
        $config = [];

        // Source-XML extracted values win; fall back to assembled config tree
        // for older Magento versions that may flatten differently.
        if ($sourceSettings['primaryFieldName'] !== null) {
            $config['primaryFieldName'] = $sourceSettings['primaryFieldName'];
            // NebulaForm reads identifierParam from dataSource.config; use the
            // same field as the request param when not specified separately.
            $config['identifierParam'] = $sourceSettings['requestFieldName']
                ?? $sourceSettings['primaryFieldName'];
        }
        if ($sourceSettings['requestFieldName'] !== null) {
            $config['requestFieldName'] = $sourceSettings['requestFieldName'];
        }
        if ($sourceSettings['dataProviderClass'] !== null) {
            $config['dataProviderClass'] = $sourceSettings['dataProviderClass'];
        }

        // Fallback: assembled config tree
        $dsKey = $this->findChildKeyByType($node, 'dataSource');
        if ($dsKey !== '' && isset($node->children[$dsKey])) {
            $dsChild = $node->children[$dsKey];
            $dsCfg = $dsChild['config'] ?? [];
            if (!isset($config['primaryFieldName']) && isset($dsCfg['primaryFieldName'])) {
                $config['primaryFieldName'] = (string) $dsCfg['primaryFieldName'];
                $config['identifierParam'] = (string) ($dsCfg['requestFieldName']
                    ?? $dsCfg['primaryFieldName']);
            }
            if (!isset($config['requestFieldName']) && isset($dsCfg['requestFieldName'])) {
                $config['requestFieldName'] = (string) $dsCfg['requestFieldName'];
            }
            if (!isset($config['dataProviderClass'])) {
                $providerClass = $this->extractDataProviderClass($dsChild);
                if ($providerClass !== null) {
                    $config['dataProviderClass'] = $providerClass;
                }
            }
        }

        return [
            'provider' => 'bridge.entity.form',
            'config' => $config,
        ];
    }

    /**
     * @param array<string, mixed> $dsChild
     */
    private function extractDataProviderClass(array $dsChild): ?string
    {
        $cfg = $dsChild['config'] ?? [];
        // The assembled config emits the data provider FQCN under componentClass
        // of a nested "dataProvider" child, or directly in the config tree.
        if (isset($cfg['dataProvider']['class'])) {
            return (string) $cfg['dataProvider']['class'];
        }
        if (isset($cfg['data']['config']['component'])) {
            // Component is just JS path; not what we want.
        }
        // A direct top-level "componentClass" on a child whose name ends with _data_source
        foreach ($dsChild['children'] ?? [] as $grandchild) {
            if (
                isset($grandchild['componentClass'])
                && ($grandchild['componentType'] ?? '') === 'dataProvider'
            ) {
                return (string) $grandchild['componentClass'];
            }
        }
        // Some captured trees expose "class" directly under config.
        if (isset($cfg['class']) && is_string($cfg['class'])) {
            return $cfg['class'];
        }
        return null;
    }

    /**
     * @param array<string, mixed> $cfg
     * @param array{submitUrl: ?string, primaryFieldName: ?string, requestFieldName: ?string, dataProviderClass: ?string} $sourceSettings
     * @return array<string, mixed>
     */
    private function extractSettings(array $cfg, array $sourceSettings): array
    {
        $settings = [];

        // Magento's <submitUrl path="…"/> in <dataSource><settings> maps to
        // Nebula's saveUrl. The form's POST goes there.
        if ($sourceSettings['submitUrl'] !== null) {
            $settings['saveUrl'] = $sourceSettings['submitUrl'];
        }

        // Assembled-config fallbacks for non-submit URLs.
        foreach (['backUrl', 'deleteUrl', 'reloadUrl', 'validateUrl'] as $urlKey) {
            if (isset($cfg[$urlKey])) {
                $settings[$urlKey] = (string) $cfg[$urlKey];
            }
        }
        if (!isset($settings['saveUrl']) && isset($cfg['saveUrl'])) {
            $settings['saveUrl'] = (string) $cfg['saveUrl'];
        }
        if (!isset($settings['saveUrl']) && isset($cfg['submitUrl'])) {
            $settings['saveUrl'] = (string) $cfg['submitUrl'];
        }

        // Mirror primaryFieldName as identifierField on settings (NebulaForm
        // reads it from there for the hidden ID input on save).
        if ($sourceSettings['primaryFieldName'] !== null) {
            $settings['identifierField'] = $sourceSettings['primaryFieldName'];
        }

        if (isset($cfg['buttons']) && is_array($cfg['buttons'])) {
            $settings['buttons'] = array_keys($cfg['buttons']);
        }
        return $settings;
    }

    private function findChildKeyByType(NodeContext $node, string $type): string
    {
        foreach ($node->children as $name => $child) {
            if (($child['componentType'] ?? '') === $type) {
                return $name;
            }
        }
        return '';
    }
}
