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
        $jsValue = json_encode(
            (string) $element->getValue(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        $disabled = $element->getDisabled() ? ' disabled="disabled"' : '';
        $alpineId = 'nebulaColor_' . preg_replace('/[^a-zA-Z0-9]/', '_', $htmlId);

        return <<<HTML
<div x-data="{$alpineId}()" class="flex items-center gap-3">
    <span :style="swatchStyle" class="nebula-color-swatch">
        <input type="color"
               :value="pickerValue"
               @input="value = \$el.value.toUpperCase()"
               aria-hidden="true"
               tabindex="-1"
               style="position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer"{$disabled}/>
    </span>
    <input id="{$htmlId}"
           name="{$name}"
           type="text"
           x-model="value"
           maxlength="64"
           class="nebula-control font-mono"{$disabled}/>
</div>
<script>
function {$alpineId}() {
    return {
        value: {$jsValue},
        get cssColor() {
            const v = this.value.trim();
            if (/^([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test(v)) return '#' + v;
            return v !== '' && CSS.supports('color', v) ? v : '';
        },
        get pickerValue() {
            const m = /^#([0-9a-f]{6}|[0-9a-f]{3})/i.exec(this.cssColor);
            if (!m) return '#000000';
            const h = m[1].length === 3 ? m[1].replace(/./g, '$&$&') : m[1];
            return '#' + h;
        },
        get swatchStyle() {
            const fill = this.cssColor ? 'background:' + this.cssColor + ';' : '';
            return 'position:relative;display:inline-block;flex:none;width:2.5rem;height:2.5rem;'
                + 'border-radius:0.375rem;overflow:hidden;border-width:1px;border-style:'
                + (this.cssColor ? 'solid' : 'dashed')
                + ';' + fill;
        }
    }
}
</script>
HTML;
    }
}
