<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

/**
 * Converter for `componentType === 'fieldset'`.
 *
 * Emits the canonical Nebula fieldset shape (matches what Nebula_Theme etc.
 * already write by hand):
 *
 *   {
 *     "label": "...",
 *     "open":  true|false,
 *     "fields": {
 *        "<fieldName>": { "label": "...", "type": "...", ... },
 *        ...
 *     }
 *   }
 *
 * Each field converter still returns its config with a top-level "name" key —
 * we strip that and use it as the fields-map key. NebulaForm reads the canonical
 * map shape (fields keyed by name).
 *
 * Nested fieldsets are flattened into the same fields map for V2; the visual
 * stacking is controlled at FormRoot level (each top-level fieldset gets its
 * own row, position increments by 10).
 */
class FieldsetConverter implements NodeConverterInterface
{
    public function supports(NodeContext $node): bool
    {
        return $node->componentType === 'fieldset';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $cfg = $node->config;
        $children = $ctx->convertChildren($node);

        $fields = [];
        foreach ($children as $childName => $childOutput) {
            if (!is_array($childOutput) || $childOutput === []) {
                continue;
            }
            // Nested fieldsets — flatten their fields into the parent.
            if (isset($childOutput['fields']) && is_array($childOutput['fields'])) {
                foreach ($childOutput['fields'] as $nestedName => $nestedField) {
                    $fields[$nestedName] = $nestedField;
                }
                continue;
            }
            // Field converter output: pull 'name' as the map key.
            $name = (string) ($childOutput['name'] ?? (($childOutput['type'] ?? '') === 'unsupported_node' ? $childName : ''));
            if ($name === '') {
                continue;
            }
            unset($childOutput['name']);
            $fields[$name] = $childOutput;
        }

        $fieldset = [
            'label' => (string) ($cfg['label'] ?? $node->name),
            'open'  => true,
            'fields' => $fields,
        ];

        if (isset($cfg['sortOrder'])) {
            $fieldset['position'] = (int) $cfg['sortOrder'];
        }
        if ($this->isCollapsible($cfg)) {
            $fieldset['collapsible'] = true;
        }

        // Carry the fieldset's own name so the parent FormRootConverter can
        // use it as the fieldsets-map key (mirrors the field 'name' pattern).
        $fieldset['_name'] = $node->name;

        return new NodeResult($fieldset);
    }

    /**
     * @param array<string, mixed> $cfg
     */
    private function isCollapsible(array $cfg): bool
    {
        $template = $cfg['template'] ?? '';
        if ($template === 'templates/form/collapsible') {
            return true;
        }
        if (isset($cfg['collapsible'])) {
            return (bool) $cfg['collapsible'];
        }
        return false;
    }
}
