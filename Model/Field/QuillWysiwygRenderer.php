<?php

declare(strict_types=1);

namespace Nebula\Quill\Model\Field;

use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Core\Api\V1\TranslatePromptInterface;
use Nebula\Core\Model\Edition;
use Nebula\Form\Model\Field\DefaultWysiwygRenderer;
use Nebula\Form\Model\Field\WysiwygRendererInterface;
use Nebula\Quill\Model\Config\QuillConfig;

class QuillWysiwygRenderer implements WysiwygRendererInterface
{
    /** Pro endpoint that translates a single Quill field (exists only when the Pro module is installed). */
    private const TRANSLATE_ROUTE = 'nebula_ai_translate/quill/translate';

    public function __construct(
        private readonly QuillConfig $quillConfig,
        private readonly DefaultWysiwygRenderer $fallbackRenderer,
        private readonly Escaper $escaper,
        private readonly RequestInterface $request,
        private readonly BackendUrl $backendUrl,
        private readonly StoreManagerInterface $storeManager,
        private readonly TranslatePromptInterface $translatePrompt,
        private readonly Edition $edition
    ) {
    }

    public function render(
        string $fieldId,
        string $fieldName,
        string $value,
        string $json,
        string $validateAttr,
        string $inputClass
    ): string {
        if (!$this->quillConfig->shouldUseQuill()) {
            return $this->fallbackRenderer->render($fieldId, $fieldName, $value, $json, $validateAttr, $inputClass);
        }

        $json = $this->withTranslateConfig($json);

        return '<div class="nebula-quill-field" x-data="nebulaField_quill(' . $json . ')">'
            . '<div class="nebula-quill-actions">'
            . '<button type="button" class="nebula-quill-toggle" @click="toggleSourceMode()" x-text="sourceMode ? \''
            . $this->escaper->escapeJs((string) __('Show Editor'))
            . '\' : \''
            . $this->escaper->escapeJs((string) __('Show HTML'))
            . '\'"></button>'
            . '<div x-show="sourceMode" x-cloak class="nebula-quill-source-actions">'
            . '<button type="button" class="nebula-quill-source-button" @click="openSourceWidgetPicker()">'
            . $this->escaper->escapeHtml((string) __('Insert Widget...'))
            . '</button>'
            . '<button type="button" class="nebula-quill-source-button" @click="openSourceImagePicker()">'
            . $this->escaper->escapeHtml((string) __('Insert Image...'))
            . '</button>'
            . '<button type="button" class="nebula-quill-source-button" @click="openSourceVariablePicker()">'
            . $this->escaper->escapeHtml((string) __('Insert Variable...'))
            . '</button>'
            . '</div>'
            . '</div>'
            . '<textarea id="' . $this->escaper->escapeHtmlAttr($fieldId) . '"'
            . ' x-ref="fallbackInput"'
            . ' @input="handleSourceInput()"'
            . ' name="' . $this->escaper->escapeHtmlAttr($fieldName) . '"'
            . ' rows="5"'
            . $validateAttr
            . ' class="' . $this->escaper->escapeHtmlAttr(trim($inputClass . ' nebula-quill-source')) . '">'
            . $this->escaper->escapeHtml($value)
            . '</textarea>'
            . '<div x-ref="editorHost" class="nebula-quill-host" hidden></div>'
            // Shown only when the stored HTML contains markup the visual editor
            // cannot represent. Loading and re-reading HTML through a Delta is
            // lossy by construction, so the value stays the stored HTML until an
            // edit actually happens — but the moment someone types, the Delta
            // becomes the truth and whatever it could not model is gone. That is
            // unavoidable; doing it without telling anyone is not. The HTML view
            // beside this notice edits the stored markup directly and loses
            // nothing. See OPEN-WAVES D21.
            . '<p x-show="lossyContent && !sourceMode" x-cloak class="nebula-quill-lossy">'
            . $this->escaper->escapeHtml(
                (string) __(
                    'This content uses markup the visual editor cannot reproduce, such as wrapper '
                    . 'elements or CSS classes. It is still intact — but editing here will drop it. '
                    . 'Switch to Show HTML to change it without losing anything.'
                )
            )
            . '</p>'
            // The companion to the warning above: when a field opens in the HTML
            // view because its markup would not survive the visual editor, say
            // so. Landing somewhere you did not choose is disorienting unless
            // the reason is on screen.
            . '<p x-show="lossyContent && sourceMode" x-cloak class="nebula-quill-lossy nebula-quill-lossy--info">'
            . $this->escaper->escapeHtml(
                (string) __(
                    'Opened in HTML view: this content uses markup the visual editor cannot '
                    . 'reproduce. Editing it here keeps that markup exactly as it is.'
                )
            )
            . '</p>'
            . $this->renderLinkDialog()
            . $this->renderTableDialog()
            . '</div>';
    }

    // The two dialogs still emit long attribute strings — the x-transition chains are
    // six attributes on one element — so the 300-char hard limit stays lifted here, the
    // same case the ruleset already exempts for .phtml. Keep them as single strings
    // rather than splitting mid-attribute.
    // phpcs:disable Generic.Files.LineLength
    private function renderLinkDialog(): string
    {
        return '<div x-show="linkDialogOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center" @keydown.escape.window="closeLinkDialog()">'
            . '<div x-show="linkDialogOpen" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" class="nebula-scrim absolute inset-0" @click="closeLinkDialog()"></div>'
            . '<div x-show="linkDialogOpen" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" class="nebula-modal--frame relative z-10 mx-4 w-full max-w-xl overflow-hidden" role="dialog" aria-modal="true" @click.stop>'
            . '<div @keydown.enter.prevent="submitLinkDialog()">'
            . '<div class="nebula-modal__head flex items-center justify-between">'
            . '<h3 class="nebula-modal__title">' . $this->escaper->escapeHtml((string) __('Insert Link')) . '</h3>'
            . '<button type="button" @click="closeLinkDialog()" class="nebula-modal__close">'
            . '<svg width="20" height="20" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>'
            . '</button>'
            . '</div>'
            . '<div class="nebula-modal__body space-y-4">'
            . '<div class="nebula-field"><label>' . $this->escaper->escapeHtml((string) __('URL')) . '</label><input x-ref="linkUrlInput" x-model="linkDialogUrl" type="url" class="nebula-control"></div>'
            . '<div class="nebula-field"><label>' . $this->escaper->escapeHtml((string) __('Text to display')) . '</label><input x-model="linkDialogText" type="text" class="nebula-control"></div>'
            . '</div>'
            . '<div class="nebula-modal__footer">'
            . '<button type="button" @click="closeLinkDialog()" class="nebula-btn nebula-btn--ghost">' . $this->escaper->escapeHtml((string) __('Cancel')) . '</button>'
            . '<button type="button" @click="submitLinkDialog()" class="nebula-btn nebula-btn--primary">' . $this->escaper->escapeHtml((string) __('Save')) . '</button>'
            . '</div>'
            . '</div>'
            . '</div>'
            . '</div>';
    }

    private function renderTableDialog(): string
    {
        return '<div x-show="tableDialogOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center" @keydown.escape.window="closeTableDialog()">'
            . '<div x-show="tableDialogOpen" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" class="nebula-scrim absolute inset-0" @click="closeTableDialog()"></div>'
            . '<div x-show="tableDialogOpen" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" class="nebula-modal--frame relative z-10 mx-4 w-full max-w-md overflow-hidden" role="dialog" aria-modal="true" @click.stop>'
            . '<div @keydown.enter.prevent="submitTableDialog()">'
            . '<div class="nebula-modal__head flex items-center justify-between">'
            . '<h3 class="nebula-modal__title">' . $this->escaper->escapeHtml((string) __('Insert Table')) . '</h3>'
            . '<button type="button" @click="closeTableDialog()" class="nebula-modal__close">'
            . '<svg width="20" height="20" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>'
            . '</button>'
            . '</div>'
            . '<div class="nebula-modal__body grid grid-cols-2 gap-4">'
            . '<div class="nebula-field"><label>' . $this->escaper->escapeHtml((string) __('Rows')) . '</label><input x-ref="tableRowsInput" x-model.number="tableRows" type="number" min="1" class="nebula-control"></div>'
            . '<div class="nebula-field"><label>' . $this->escaper->escapeHtml((string) __('Columns')) . '</label><input x-model.number="tableColumns" type="number" min="1" class="nebula-control"></div>'
            . '</div>'
            . '<div class="nebula-modal__footer">'
            . '<button type="button" @click="closeTableDialog()" class="nebula-btn nebula-btn--ghost">' . $this->escaper->escapeHtml((string) __('Cancel')) . '</button>'
            . '<button type="button" @click="submitTableDialog()" class="nebula-btn nebula-btn--primary">' . $this->escaper->escapeHtml((string) __('Insert')) . '</button>'
            . '</div>'
            . '</div>'
            . '</div>'
            . '</div>';
    }
    // phpcs:enable Generic.Files.LineLength

    /**
     * Merge a `translate` block into the field's Alpine config JSON. The JSON arrives
     * escaped for the x-data attribute, with numeric entities such as `&#x7B;` that only
     * html_entity_decode understands, so decode, add the block, and re-encode. A field with no
     * decodable config is returned untouched.
     */
    private function withTranslateConfig(string $json): string
    {
        $decoded = json_decode(html_entity_decode($json, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
        if (!is_array($decoded)) {
            return $json;
        }

        $decoded['translate'] = $this->buildTranslateConfig();
        $decoded['mediaUrl'] = $this->mediaBaseUrl();

        return htmlspecialchars(
            (string) json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ENT_QUOTES,
            'UTF-8'
        );
    }

    /**
     * The Translate-button policy for the current request scope:
     * - `available` when the Pro AI-translate module is installed AND a single store view is
     *   being edited (translating only makes sense into one store view's language);
     * - `upsell` when Pro is absent on a store-view scope and upgrade prompts are enabled;
     * - `hidden` otherwise (default scope / "All Store Views", or marketing disabled) — the button
     *   does not appear, since even with Pro it is hidden off a store view.
     *
     * @return array<string, mixed>
     */
    private function buildTranslateConfig(): array
    {
        $storeId = (int) $this->request->getParam('store');
        if ($storeId <= 0) {
            return ['mode' => 'hidden'];
        }

        if ($this->edition->isPro()) {
            return [
                'mode' => 'available',
                'url' => $this->backendUrl->getUrl(self::TRANSLATE_ROUTE),
                'storeId' => $storeId,
                'label' => $this->storeLabel($storeId),
            ];
        }

        if ($this->translatePrompt->isMarketingEnabled()) {
            return [
                'mode' => 'upsell',
                'upsell' => $this->translatePrompt->getDialogPayload(),
            ];
        }

        return ['mode' => 'hidden'];
    }

    private function mediaBaseUrl(): string
    {
        try {
            return (string) $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
        } catch (\Throwable) {
            return '';
        }
    }

    private function storeLabel(int $storeId): string
    {
        try {
            return (string) $this->storeManager->getStore($storeId)->getName();
        } catch (\Throwable) {
            return '';
        }
    }
}
