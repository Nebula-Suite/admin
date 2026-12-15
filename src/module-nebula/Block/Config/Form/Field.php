<?php

declare(strict_types=1);

namespace Nebula\Core\Block\Config\Form;

use Magento\Backend\Block\Template\Context;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Obscure;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Nebula\Core\Api\V1\AdminThemeStateInterface;

/**
 * Nebula config field renderer.
 * Replaces <table>/<tr>/<td> with <div> grid + Alpine.js for inherit toggle.
 */
class Field extends \Magento\Config\Block\System\Config\Form\Field
{
    /** Element data key under which a plugin hands over scope hint html for the value cell. */
    public const SCOPE_HINT = 'nebula_scope_hint';

    private ?string $elementHtmlOverride = null;

    public function __construct(
        Context $context,
        private readonly AdminThemeStateInterface $themeState,
        array $data = [],
        ?SecureHtmlRenderer $secureRenderer = null
    ) {
        parent::__construct($context, $data, $secureRenderer);
    }

    public function setElementHtml(string $html): self
    {
        $this->elementHtmlOverride = $html;

        return $this;
    }

    protected function _getElementHtml(AbstractElement $element): string
    {
        return $this->elementHtmlOverride ?? parent::_getElementHtml($element);
    }

    public function render(AbstractElement $element): string
    {
        if (!$this->themeState->isNebulaRendering()) {
            return parent::render($element);
        }

        $isCheckboxRequired = $this->_isInheritCheckboxRequired($element);
        $isInherited = (bool) $element->getInherit();

        if ($isInherited && $isCheckboxRequired) {
            $element->setDisabled(true);
        }

        if ($element->getIsDisableInheritance()) {
            $element->setReadonly(true);
        }

        $htmlId = $element->getHtmlId();
        $inheritId = $htmlId . '_inherit';
        $alpineId = 'nebula_' . preg_replace('/[^a-zA-Z0-9]/', '_', $htmlId);

        $html = '<div id="row_' . $htmlId . '" '
            . 'class="nebula-config-field" '
            . ($isCheckboxRequired ? 'x-data="' . $alpineId . '()"' : '')
            . '>';

        // Label
        $html .= '<div class="nebula-config-label">';
        $html .= '<label for="' . $htmlId . '">';
        $html .= '<span' . $this->_renderScopeLabel($element) . '>' . $element->getLabel() . '</span>';
        $html .= '</label>';
        $html .= '</div>';

        // Value
        $html .= '<div class="nebula-config-value">';
        if ($isCheckboxRequired) {
            $html .= '<div :class="inherited ? \'nebula-config-inherited pointer-events-none\' : \'\'">';
        }
        if ($element instanceof Obscure) {
            $html .= $this->renderObscureValue($element);
        } else {
            $html .= $this->_getElementHtml($element);
        }
        if ($element->getComment()) {
            $html .= '<p class="nebula-config-note">' . $element->getComment() . '</p>';
        }
        if ($isCheckboxRequired) {
            $html .= '</div>';
        }
        $html .= $this->takeScopeHint($element);
        $html .= '</div>';

        // Inherit checkbox
        if ($isCheckboxRequired) {
            $namePrefix = preg_replace('#\[value\](\[\])?$#', '', $element->getName());
            $checkedAttr = $isInherited ? ' checked="checked"' : '';
            $disabledAttr = $element->getIsDisableInheritance() ? ' disabled="disabled" readonly="1"' : '';

            $html .= '<div class="nebula-config-inherit">';
            $html .= '<label class="nebula-inherit-toggle" for="' . $inheritId . '">';
            $html .= '<input id="' . $inheritId . '" '
                . 'name="' . $namePrefix . '[inherit]" '
                . 'type="checkbox" value="1" '
                . 'class="nebula-inherit-checkbox" '
                . '@change="onToggle($el)" '
                . $checkedAttr . $disabledAttr . '/>';
            $html .= '<span class="nebula-inherit-label">' . $this->_getInheritCheckboxLabel($element) . '</span>';
            $html .= '</label>';
            $html .= '</div>';
        }

        $html .= '</div>';

        // Alpine component for this field
        if ($isCheckboxRequired) {
            $html .= '<script>'
                . 'function ' . $alpineId . '() {'
                . '  return {'
                . '    inherited: ' . ($isInherited ? 'true' : 'false') . ','
                . '    onToggle(el) {'
                . '      this.inherited = el.checked;'
                . '      const row = el.closest(".nebula-config-field");'
                . '      row.querySelectorAll("select, input:not(.nebula-inherit-checkbox), textarea").forEach(function(inp) {'
                . '        inp.disabled = el.checked;'
                . '      });'
                . '    }'
                . '  }'
                . '}'
                . '</script>';
        }

        return $html;
    }

    /**
     * The scope hint html a plugin left on the element (Nebula_Theme's RenderScopeHint), printed outside
     * the inherited wrapper so its links stay clickable and at full contrast. Taking it tells the plugin
     * not to place it itself.
     *
     * @param AbstractElement $element
     * @return string
     */
    private function takeScopeHint(AbstractElement $element): string
    {
        $hint = (string) $element->getData(self::SCOPE_HINT);
        $element->unsetData(self::SCOPE_HINT);

        return $hint;
    }

    /**
     * An obscured (encrypted) value with a reveal-before-save eye.
     *
     * The eye works on unsaved input only. A saved value never reaches the
     * browser — the element renders Magento's `******` placeholder — so the
     * component (`nebulaObscureField`, theme `components/config-form.ts`)
     * keeps the eye disabled until the value differs from what was rendered.
     */
    private function renderObscureValue(AbstractElement $element): string
    {
        $show = $this->escapeJs((string) __('Show the typed value'));
        $hide = $this->escapeJs((string) __('Hide the typed value'));
        $pristine = $this->escapeJs((string) __('Enter a new value to be able to show it'));

        return '<div class="nebula-obscure-value" x-data="nebulaObscureField">'
            . $this->_getElementHtml($element)
            . '<button type="button" class="nebula-obscure-eye" '
            . 'role="switch" '
            . '@click="toggle()" '
            . ':disabled="!dirty" '
            . ':aria-checked="revealed" '
            . ':aria-label="revealed ? \'' . $hide . '\' : \'' . $show . '\'" '
            . ':title="dirty ? (revealed ? \'' . $hide . '\' : \'' . $show . '\') : \'' . $pristine . '\'">'
            . '<i class="fa-solid text-xs" :class="revealed ? \'fa-eye-slash\' : \'fa-eye\'" aria-hidden="true"></i>'
            . '</button>'
            . '</div>';
    }
}
