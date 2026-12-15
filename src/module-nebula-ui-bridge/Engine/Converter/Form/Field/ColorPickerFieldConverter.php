<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form\Field;

use Nebula\UiBridge\Engine\Converter\Form\AbstractFormFieldConverter;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

/**
 * ColorPicker compat — Nebula has no color primitive, so emit a snippet field
 * that renders via the bridge's `bridge_color_picker` template.
 */
class ColorPickerFieldConverter extends AbstractFormFieldConverter
{
    protected function matchesFormElement(NodeContext $node): bool
    {
        $component = $node->config['component'] ?? '';
        if ($component === 'Magento_Ui/js/form/element/color-picker') {
            return true;
        }
        return ($node->config['formElement'] ?? '') === 'colorPicker';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $field = $this->baseField($node, 'snippet');
        $field['renderer'] = 'snippet.bridge_color_picker';
        $field['data'] = [
            'name' => $node->name,
            'label' => $node->config['label'] ?? $node->name,
            'default' => $node->config['default'] ?? null,
        ];
        return new NodeResult($field);
    }
}
