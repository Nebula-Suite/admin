<?php

declare(strict_types=1);

namespace Nebula\Core\Block\Config\Form;

use Magento\Backend\Block\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\Helper\Js;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Nebula\Core\Api\V1\AdminThemeStateInterface;

/**
 * Nebula config fieldset renderer.
 * Alpine.js collapsible cards with pin support.
 */
class Fieldset extends \Magento\Config\Block\System\Config\Form\Fieldset
{
    public function __construct(
        Context $context,
        Session $authSession,
        Js $jsHelper,
        private readonly AdminThemeStateInterface $themeState,
        array $data = [],
        ?SecureHtmlRenderer $secureRenderer = null
    ) {
        parent::__construct($context, $authSession, $jsHelper, $data, $secureRenderer);
    }

    /**
     * For subclasses, which override rendering of their own and have to stand down with it.
     */
    protected function isNebulaRendering(): bool
    {
        return $this->themeState->isNebulaRendering();
    }

    private function getPinnedSections(): array
    {
        $user = $this->_authSession->getUser();
        $extra = $user ? ($user->getExtra() ?: []) : [];

        return $extra['nebulaPinnedSections'] ?? [];
    }

    private function isPinned(AbstractElement $element): bool
    {
        return in_array($element->getId(), $this->getPinnedSections());
    }

    protected function _getHeaderHtml($element): string
    {
        if (!$this->themeState->isNebulaRendering()) {
            return (string) parent::_getHeaderHtml($element);
        }

        $htmlId = $element->getHtmlId();
        $legend = $element->getLegend();
        $isPinned = $this->isPinned($element);
        $sectionId = $element->getId();

        // Pinned sections are always open; otherwise closed by default
        $isOpen = $isPinned ? true : (bool) $this->_isCollapseState($element);

        $group = $element->getGroup();
        $cssClass = isset($group['fieldset_css']) ? $group['fieldset_css'] : '';
        $pinUrl = $this->getUrl('nebula/config/pin');

        // id="row_<htmlId>" on the outer wrapper so config-depends.ts can
        // toggle the entire group when it carries a <depends> in system.xml
        // (e.g. Security.txt contact_information / other_information depend
        // on general/enabled).
        $rowAttr = ' id="row_' . $htmlId . '"';
        $html = '';
        if ($element->getIsNested()) {
            $html .= '<div' . $rowAttr . ' class="nebula-config-group-nested ' . $cssClass . '">';
        } else {
            $html .= '<div' . $rowAttr . ' class="nebula-config-group ' . $cssClass . '">';
        }

        // Native <details> disclosure — the browser owns open/close, keyboard and
        // a11y (no x-show / x-collapse). A thin Alpine wrapper (nebulaFieldset)
        // mirrors the open state into the config_state hidden input so Magento
        // remembers collapsed sections, and runs the pin AJAX. No inline <script>.
        $xData = 'nebulaFieldset(' . ($isOpen ? 'true' : 'false') . ', ' . ($isPinned ? 'true' : 'false')
            . ", '" . addslashes($sectionId) . "', '" . addslashes($pinUrl) . "')";

        $html .= '<details class="nebula-fieldset-card" x-data="' . $xData . '"'
            . ' @toggle="open = $event.target.open"'
            . ($isOpen ? ' open' : '') . '>';

        // Header is the <summary> (the native toggle).
        $html .= '<summary class="nebula-fieldset-header">';
        $html .= '<span class="nebula-fieldset-toggle">';
        // Chevron icon — rotates on [open] via CSS (.nebula-fieldset-chevron).
        $html .= '<svg width="16" height="16" class="nebula-fieldset-chevron shrink-0" '
            . 'xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">'
            . '<path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5"/>'
            . '</svg>';
        $html .= '<span class="nebula-fieldset-title">' . $legend . '</span>';
        $html .= '</span>';

        // Pin button — stop+prevent so clicking it does NOT toggle the <summary>.
        $html .= '<button type="button" @click.stop.prevent="togglePin()" '
            . 'class="nebula-fieldset-pin" '
            . ':class="pinned ? \'nebula-fieldset-pinned\' : \'\'" '
            . ':title="pinned ? \'Unpin section\' : \'Pin section\'">'
            . '<svg width="16" height="16" xmlns="http://www.w3.org/2000/svg" '
            . ':fill="pinned ? \'currentColor\' : \'none\'" '
            . 'viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">'
            . '<path stroke-linecap="round" stroke-linejoin="round" '
            . 'd="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>'
            . '<path stroke-linecap="round" stroke-linejoin="round" '
            . 'd="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z"/>'
            . '</svg>'
            . '</button>';

        $html .= '</summary>';

        // Open-state mirror for Magento's collapsed-section persistence.
        $html .= '<input id="' . $htmlId . '-state" name="config_state[' . $sectionId . ']" '
            . 'type="hidden" :value="open ? 1 : 0"/>';

        // Body — native <details> hides it when the section is collapsed.
        $html .= '<div class="nebula-fieldset-body">';

        if ($element->getComment()) {
            $html .= '<p class="nebula-fieldset-comment">' . $element->getComment() . '</p>';
        }

        return $html;
    }

    protected function _getFooterHtml($element): string
    {
        if (!$this->themeState->isNebulaRendering()) {
            return (string) parent::_getFooterHtml($element);
        }

        $html = '</div>'; // nebula-fieldset-body
        $html .= '</details>'; // nebula-fieldset-card
        $html .= '</div>'; // nebula-config-group

        return $html;
    }

    protected function _getExtraJs($element): string
    {
        if (!$this->themeState->isNebulaRendering()) {
            return (string) parent::_getExtraJs($element);
        }

        return '';
    }

    /**
     * Nebula collapses every config group by default and uses the pin feature
     * for persistent open state. The vendor "expanded" attribute (e.g.
     * payment/other_payment_methods declares <attribute type="expanded">1)
     * makes the base implementation short-circuit to "open" on every render,
     * so the user can never keep such a group collapsed — it re-opens after
     * each save. Neutralise that attribute, then delegate to the base logic so
     * the single-field-form, dependent-field and saved per-user state handling
     * are all preserved.
     */
    protected function _isCollapseState($element)
    {
        if (!$this->themeState->isNebulaRendering()) {
            return parent::_isCollapseState($element);
        }

        $expanded = $element->getData('expanded');
        if (!$expanded) {
            return parent::_isCollapseState($element);
        }

        $element->setData('expanded', false);
        try {
            return parent::_isCollapseState($element);
        } finally {
            $element->setData('expanded', $expanded);
        }
    }

    protected function _getChildrenElementsHtml($element): string
    {
        if (!$this->themeState->isNebulaRendering()) {
            return (string) parent::_getChildrenElementsHtml($element);
        }

        $elements = '';
        foreach ($element->getElements() as $field) {
            $renderer = $field->getRenderer();
            $isVendorFieldRenderer = $renderer !== null
                && !($renderer instanceof Field)
                && !($renderer instanceof self);

            if (!$isVendorFieldRenderer) {
                // Nested Fieldset (renderer is self) or already-nebula Field — render straight through.
                $elements .= $field->toHtml();
                continue;
            }

            // Run vendor renderer for its gate/state side-effects + capture custom control HTML,
            // then discard its <td> wrapper and re-emit through nebula chrome.
            $vendorHtml = (string) $renderer->render($field);
            if (trim($vendorHtml) === '') {
                continue;
            }

            $controlHtml = $this->extractValueCellInner($vendorHtml);
            if ($controlHtml === null) {
                // Renderer produced complete HTML on its own (FieldArray plugin,
                // custom block emitting full markup, etc.) — no <td class="value">
                // to extract. Re-rendering through nebula Field would crash on
                // array-valued elements via $element->getElementHtml(). Emit verbatim.
                $elements .= $vendorHtml;
                continue;
            }

            /** @var Field $nebulaRenderer */
            $nebulaRenderer = $this->getLayout()->createBlock(Field::class);
            $nebulaRenderer->setElementHtml($controlHtml);
            $elements .= $nebulaRenderer->render($field);
        }

        return $elements;
    }

    private function extractValueCellInner(string $html): ?string
    {
        if (!str_contains($html, 'class="value"') && !str_contains($html, "class='value'")) {
            return null;
        }

        libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        $doc->loadHTML(
            '<?xml encoding="UTF-8"><div>' . $this->expandAlpineEventShorthand($html) . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();

        $xpath = new \DOMXPath($doc);
        $node = $xpath->query('//td[contains(concat(" ", normalize-space(@class), " "), " value ")]')->item(0);
        if ($node === null) {
            return null;
        }

        // Strip vendor's <p class="note">…</p> — nebula chrome emits its own
        // .nebula-config-note from $element->getComment(), and keeping vendor's
        // copy here would double-render every commented field.
        foreach ($xpath->query('.//p[contains(concat(" ", normalize-space(@class), " "), " note ")]', $node) as $noteNode) {
            $noteNode->parentNode?->removeChild($noteNode);
        }

        $inner = '';
        foreach ($node->childNodes as $child) {
            $inner .= $doc->saveHTML($child);
        }

        return trim($inner);
    }

    /**
     * libxml silently drops attribute names it cannot parse, Alpine's `@click` shorthand among
     * them, so a vendor-rendered control lost its handlers here. `x-on:` is the same binding.
     */
    private function expandAlpineEventShorthand(string $html): string
    {
        if (!str_contains($html, '@')) {
            return $html;
        }

        // A PCRE failure (JIT stack exhausted on a tag with thousands of attributes) returns null;
        // keep the markup unrewritten rather than blank the control.
        $rewritten = preg_replace_callback(
            '/<[a-zA-Z][^\s\/>]*(?:\s+[^\s=\/>]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?)*\s*\/?>/',
            static fn (array $tag): string => preg_replace_callback(
                '/"[^"]*"|\'[^\']*\'|(?<=\s)@(?=[a-zA-Z])/',
                static fn (array $m): string => $m[0] === '@' ? 'x-on:' : $m[0],
                $tag[0]
            ) ?? $tag[0],
            $html
        );

        return $rewritten === null || $rewritten === '' ? $html : $rewritten;
    }
}
