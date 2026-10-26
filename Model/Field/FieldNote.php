<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Field;

use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\Config\DataInterfaceFactory;
use Magento\Framework\Escaper;
use Nebula\Form\Block\EavForm;

/**
 * The help under an EAV field: its note, and for a field that fills a slot on a storefront page, a
 * schematic of that page with the slot marked.
 *
 * A module documents its category and product attributes the Magento way, with a `notice` in its
 * `category_form.xml` or `product_form.xml`. Nebula renders those forms from a JSON definition, so
 * the notice is read here from the same merged UI component config core's form reads.
 */
class FieldNote
{
    private const CARDS_PER_ROW = 4;

    private const ROW_KINDS = ['heading', 'tiles', 'cards', 'band', 'media'];

    /** The window event a slot toggle sends the page overview. */
    private const MARK_EVENT = 'nebula-overview-mark';

    private const OVERVIEW_ID = 'nebula-page-overview';

    /** Gap in px between the toggle and its tip. */
    private const TIP_GAP = 6;

    /** The overview keeps this far from the viewport's sides, matching its `100vw - 32px` cap. */
    private const OVERVIEW_EDGE = 16;

    /**
     * The tip is fixed rather than absolute so a section panel's `overflow: hidden` cannot clip it.
     * It opens below the toggle, or above when it would pass the viewport bottom, and closes on any
     * scroll since a fixed tip would drift from its toggle.
     */
    private const TIP_STATE = '{ open: false, top: 0, left: 0,'
        . ' show() { this.open = true; this.$nextTick(() => {'
        . ' const r = this.$refs.toggle.getBoundingClientRect(), t = this.$refs.tip;'
        . ' this.top = r.bottom + %1$d + t.offsetHeight > innerHeight ? r.top - %1$d - t.offsetHeight : r.bottom + %1$d;'
        . ' this.left = Math.max(%1$d, Math.min(r.left, innerWidth - t.offsetWidth - %1$d)); }); } }';

    /**
     * The overview opens below its anchor, or above when it would pass the viewport bottom, and
     * follows it on scroll. Set directly, since it is measured the frame after it shows.
     */
    private const OVERVIEW_STATE = '{ marked: \'\', name: \'\', anchor: null,'
        . ' place() { if (!this.anchor || !this.$el.matches(\':popover-open\')) return;'
        . ' const r = this.anchor.getBoundingClientRect(), h = this.$el.offsetHeight, w = this.$el.offsetWidth;'
        . ' this.$el.style.top = (r.bottom + %1$d + h <= innerHeight'
        . ' ? r.bottom + %1$d : Math.max(%1$d, r.top - %1$d - h)) + \'px\';'
        . ' this.$el.style.left = Math.max(%2$d, Math.min(r.left, innerWidth - w - %2$d)) + \'px\'; } }';

    /** @var array<string, array<string, string>> */
    private array $notices = [];

    /**
     * @param DataInterfaceFactory $uiConfigFactory
     * @param Escaper $escaper
     * @param array<string, string> $uiComponents entity type code => the UI component form for it
     */
    public function __construct(
        private readonly DataInterfaceFactory $uiConfigFactory,
        private readonly Escaper $escaper,
        private readonly array $uiComponents = []
    ) {
    }

    /**
     * The note for a field: the definition's own, else the module's UI component `notice`, else the
     * attribute's note. A definition silences a notice that does not fit Nebula with `"note": ""`.
     *
     * @param EavForm $block
     * @param string $attrCode
     * @param AbstractAttribute $attribute
     * @param array<string, mixed> $overrides
     * @return string
     */
    public function text(EavForm $block, string $attrCode, AbstractAttribute $attribute, array $overrides): string
    {
        if (isset($overrides['note'])) {
            return (string) $overrides['note'];
        }

        return $this->notices($block->getEntityTypeCode())[$attrCode]
            ?? (string) ($attribute->getNote() ?? '');
    }

    /**
     * The note paragraph, followed by the placement schematic when the field has one.
     *
     * @param string $note
     * @param mixed $placement the field's `placement` override
     * @param string $fieldId
     * @return string
     */
    public function html(string $note, mixed $placement, string $fieldId): string
    {
        $html = $note !== ''
            ? '<p class="nebula-form-row__note">' . $this->escaper->escapeHtml($note) . '</p>'
            : '';

        return is_array($placement) ? $html . $this->placement($placement, $fieldId) : $html;
    }

    /**
     * The schematic drawn inline, for a section that shows where its fields appear: the page, then
     * its title and caption. Empty when the placement has no known rows.
     *
     * @param array<string, mixed> $placement `title`, `caption` and `rows`, as a field's `placement`
     * @return string
     */
    public function schematic(array $placement): string
    {
        $rows = $this->rows($placement);
        if ($rows === '') {
            return '';
        }

        $title = (string) ($placement['title'] ?? '');
        $caption = (string) ($placement['caption'] ?? '');
        $text = ($title !== '' ? '<strong class="nebula-placement__title">' . $this->escaper->escapeHtml(__($title)) . '</strong>' : '')
            . ($caption !== '' ? '<span class="nebula-placement__caption">' . $this->escaper->escapeHtml(__($caption)) . '</span>' : '');

        return '<figure class="nebula-placement-figure">'
            . '<div class="nebula-placement__page" aria-hidden="true">' . $rows . '</div>'
            . ($text !== '' ? '<figcaption>' . $text . '</figcaption>' : '')
            . '</figure>';
    }

    /**
     * A "Where this appears" button that shows the schematic on hover or focus. Escape hides it
     * again without moving the pointer or focus.
     *
     * @param array<string, mixed> $placement
     * @param string $fieldId
     * @return string
     */
    private function placement(array $placement, string $fieldId): string
    {
        $slot = (string) ($placement['slot'] ?? '');
        if ($slot !== '') {
            return $this->slotToggle($slot);
        }

        $rows = $this->rows($placement);
        if ($rows === '') {
            return '';
        }

        $tipId = $this->escaper->escapeHtmlAttr($fieldId . '-placement');
        $caption = (string) ($placement['caption'] ?? '');

        return '<div class="nebula-placement"'
            . ' x-data="' . sprintf(self::TIP_STATE, self::TIP_GAP) . '"'
            . ' @mouseenter="show()" @mouseleave="open = false" @focusin="show()" @focusout="open = false"'
            . ' @keydown.escape="open = false" @scroll.window.capture="open = false">'
            . '<button type="button" class="nebula-placement__toggle" x-ref="toggle" aria-describedby="' . $tipId . '">'
            . $this->escaper->escapeHtml(__('Where this appears')) . '</button>'
            . '<div class="nebula-placement__tip" role="tooltip" id="' . $tipId . '" x-ref="tip"'
            . ' :class="{ \'is-open\': open }" :style="`top: ${top}px; left: ${left}px`">'
            . '<div class="nebula-placement__page" aria-hidden="true">' . $rows . '</div>'
            . ($caption !== '' ? '<p class="nebula-placement__caption">' . $this->escaper->escapeHtml(__($caption)) . '</p>' : '')
            . '</div></div>';
    }

    /**
     * A "Where this appears" button that opens the page overview as a popover beside it, with the
     * field's slot marked. Clicking another field's button while it is open moves it there.
     *
     * @param string $slot
     * @return string
     */
    private function slotToggle(string $slot): string
    {
        $click = 'const d = { slot: \'' . $this->escaper->escapeJs($slot) . '\', anchor: $el };'
            . ' $dispatch(\'' . self::MARK_EVENT . '\', d); if (d.stay) $event.preventDefault()';

        return '<div class="nebula-placement">'
            . '<button type="button" class="nebula-placement__toggle" popovertarget="' . self::OVERVIEW_ID . '"'
            . ' @click="' . $this->escaper->escapeHtmlAttr($click) . '">'
            . $this->escaper->escapeHtml(__('Where this appears')) . '</button></div>';
    }

    /**
     * The page overview: the storefront page as labelled rows, one per slot, in a popover that a
     * field's "Where this appears" opens with its slot marked. Empty when no slot has a known kind.
     *
     * @param array<int, mixed> $slots `id`, `label`, `kind` and `page`, top to bottom
     * @param string $title
     * @return string
     */
    public function overview(array $slots, string $title): string
    {
        $pages = '';
        $rows = '';
        $heading = '';
        foreach ($slots as $slot) {
            if (!is_array($slot) || !in_array($slot['kind'] ?? null, self::ROW_KINDS, true)) {
                continue;
            }
            if (isset($slot['page']) && $rows !== '') {
                $pages .= $this->overviewPage($rows, $heading);
                $rows = '';
            }
            if (isset($slot['page'])) {
                $heading = (string) $slot['page'];
            }
            $rows .= $this->overviewRow($slot);
        }
        if ($rows === '') {
            return '';
        }
        $pages .= $this->overviewPage($rows, $heading);

        $label = $this->escaper->escapeHtmlAttr(__($title));

        return '<div class="nebula-page-overview" id="' . self::OVERVIEW_ID . '" popover role="dialog"'
            . ' aria-label="' . $label . '"'
            . ' x-data="' . sprintf(self::OVERVIEW_STATE, self::TIP_GAP, self::OVERVIEW_EDGE) . '"'
            . ' @' . self::MARK_EVENT . '.window="const d = $event.detail;'
            . ' d.stay = $el.matches(\':popover-open\') && d.slot !== marked;'
            . ' marked = d.slot; anchor = d.anchor;'
            . ' name = $el.querySelector(`[data-slot=\'${marked}\']`)?.dataset.label ?? \'\';'
            . ' requestAnimationFrame(() => place())"'
            . ' @scroll.window.capture="place()" @resize.window="place()">'
            . '<div class="nebula-page-overview__head">'
            . '<h2 class="nebula-page-overview__title">' . $this->escaper->escapeHtml(__($title)) . '</h2>'
            . '<button type="button" class="nebula-page-overview__close" popovertarget="' . self::OVERVIEW_ID . '"'
            . ' popovertargetaction="hide" aria-label="' . $this->escaper->escapeHtmlAttr(__('Close')) . '">&times;</button>'
            . '</div>'
            . '<div class="nebula-page-overview__pages">' . $pages . '</div>'
            . '<p class="sr-only" aria-live="polite" x-text="name"></p>'
            . '</div>';
    }

    /**
     * @param string $rows
     * @param string $heading
     * @return string
     */
    private function overviewPage(string $rows, string $heading): string
    {
        return '<div class="nebula-page-overview__page">'
            . ($heading !== '' ? '<h3 class="nebula-page-overview__heading">' . $this->escaper->escapeHtml(__($heading)) . '</h3>' : '')
            . '<ol class="nebula-page-overview__slots">' . $rows . '</ol></div>';
    }

    /**
     * One slot: its schematic row beside its label. A slot with an id can be marked.
     *
     * @param array<string, mixed> $slot
     * @return string
     */
    private function overviewRow(array $slot): string
    {
        $id = (string) ($slot['id'] ?? '');
        $label = (string) ($slot['label'] ?? '');
        $attrs = $id === '' ? '' : ' data-slot="' . $this->escaper->escapeHtmlAttr($id) . '"'
            . ' data-label="' . $this->escaper->escapeHtmlAttr(__($label)) . '"'
            . ' :class="{ \'is-marked\': marked === \'' . $this->escaper->escapeHtmlAttr($this->escaper->escapeJs($id)) . '\' }"';

        return '<li class="nebula-page-overview__slot"' . $attrs . '>'
            . '<span class="nebula-page-overview__row" aria-hidden="true">' . $this->row((string) $slot['kind'], false) . '</span>'
            . '<span class="nebula-page-overview__label">' . $this->escaper->escapeHtml(__($label)) . '</span>'
            . '</li>';
    }

    /**
     * The schematic's rows, skipping unknown kinds.
     *
     * @param array<string, mixed> $placement
     * @return string
     */
    private function rows(array $placement): string
    {
        $rows = '';
        foreach ((array) ($placement['rows'] ?? []) as $row) {
            if (is_array($row) && in_array($row['kind'] ?? null, self::ROW_KINDS, true)) {
                $rows .= $this->row((string) $row['kind'], $row['mark'] ?? false);
            }
        }

        return $rows;
    }

    /**
     * One row of the schematic. A `cards` row marks the card at index `mark`; any other row is
     * marked whole when `mark` is true.
     *
     * @param string $kind
     * @param mixed $mark
     * @return string
     */
    private function row(string $kind, mixed $mark): string
    {
        $class = 'nebula-placement__' . $kind;
        if ($kind !== 'cards') {
            return '<div class="' . $class . ($mark === true ? ' is-marked' : '') . '"></div>';
        }

        $cards = '';
        for ($i = 0; $i < self::CARDS_PER_ROW; $i++) {
            $cards .= '<span' . ($mark === $i ? ' class="is-marked"' : '') . '></span>';
        }

        return '<div class="' . $class . '">' . $cards . '</div>';
    }

    /**
     * Field notices from the entity's UI component form, by field name.
     *
     * @param string $entityTypeCode
     * @return array<string, string>
     */
    private function notices(string $entityTypeCode): array
    {
        $component = $this->uiComponents[$entityTypeCode] ?? null;
        if ($component === null) {
            return [];
        }

        if (!isset($this->notices[$component])) {
            $config = $this->uiConfigFactory->create(['componentName' => $component])->get($component);
            $this->notices[$component] = $this->collect(is_array($config) ? $config : []);
        }

        return $this->notices[$component];
    }

    /**
     * @param array<string, mixed> $node
     * @return array<string, string>
     */
    private function collect(array $node): array
    {
        $notices = [];
        foreach ((array) ($node['children'] ?? []) as $name => $child) {
            if (!is_array($child)) {
                continue;
            }
            $notice = $child['arguments']['data']['config']['notice'] ?? null;
            if ($notice !== null && (string) $notice !== '') {
                $notices[(string) $name] = (string) $notice;
            }
            $notices += $this->collect($child);
        }

        return $notices;
    }
}
