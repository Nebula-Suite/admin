<?php

declare(strict_types=1);

namespace Nebula\Core\Block\Config\Form\Field;

use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Nebula color picker field renderer.
 * Renders an Alpine.js color input alongside the text input.
 */
class Color extends \Nebula\Core\Block\Config\Form\Field
{
    protected function _getElementHtml(AbstractElement $element): string
    {
        $htmlId = $element->getHtmlId();
        $name = $element->getName();
        $value = trim((string) $element->getEscapedValue(), '#');
        $disabled = $element->getDisabled() ? ' disabled="disabled"' : '';
        $alpineId = 'nebulaColor_' . preg_replace('/[^a-zA-Z0-9]/', '_', $htmlId);

        return <<<HTML
<div x-data="{$alpineId}()" class="flex items-center gap-3">
    <input type="color"
           :value="'#' + hex"
           @input="hex = \$el.value.replace('#', '').toUpperCase()"
           class="nebula-control nebula-control--color appearance-none [&::-webkit-color-swatch-wrapper]:p-0 [&::-webkit-color-swatch]:rounded-md [&::-webkit-color-swatch]:border-0 [&::-moz-color-swatch]:rounded-md [&::-moz-color-swatch]:border-0"{$disabled}/>
    <input id="{$htmlId}"
           name="{$name}"
           type="text"
           x-model="hex"
           maxlength="6"
           placeholder="FFFFFF"
           class="nebula-control font-mono"{$disabled}/>

</div>
<script>
function {$alpineId}() {
    return { hex: '{$value}' }
}
</script>
HTML;
    }
}
