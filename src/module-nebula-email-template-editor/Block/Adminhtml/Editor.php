<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Email\Model\Template as EmailTemplate;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Store\Model\ScopeInterface;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory as ThemeCollectionFactory;
use Nebula\EmailTemplateEditor\Model\EntityType\TemplateEntityTypes;
use Nebula\EmailTemplateEditor\Model\Partial\PartialManager;
use Nebula\EmailTemplateEditor\Model\Store\PreviewStoreList;

/**
 * The Nebula email editor page block.
 *
 * Emits the editor markup's config JSON blob (`EmailEditorConfig` in
 * `ts/email/types.ts`) — store views + their resolved theme, the frontend theme
 * catalog (for the force-theme override), the endpoint URLs, the form key, and
 * the record currently being edited: a DB template (`mode=template`) or the
 * live header/footer partial (`mode=header|footer`, resolved via
 * {@see \Nebula\EmailTemplateEditor\Model\Partial\PartialManager::get()} —
 * the same config-selected override lookup the frontend
 * `{{template config_path="..."}}` directive uses, so the editor always opens
 * on whatever is really wired for that store).
 *
 * `mode` and the DB `id` (template mode only) are read straight off the
 * request rather than passed in from the controller: the controller only owns
 * page chrome (title, active menu), and every mode this page can render is
 * reachable from a single GET route, so the block is the natural single owner
 * of "what does this request want to edit".
 */
class Editor extends Template
{
    private const MODES = ['template', 'header', 'footer'];

    /** @var array<string,mixed>|null memoized {@see buildConfig()} result */
    private ?array $config = null;

    private ?string $recordEntityType = null;

    public function __construct(
        private readonly \Magento\Email\Model\Template\Config $emailConfig,
        Context $context,
        private readonly PreviewStoreList $previewStoreList,
        private readonly TemplateFactory $templateFactory,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ThemeCollectionFactory $themeCollectionFactory,
        private readonly ComponentRegistrar $componentRegistrar,
        private readonly PartialManager $partialManager,
        private readonly TemplateEntityTypes $entityTypes,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The `EmailEditorConfig` blob, `</script>`-safe (JSON_HEX_* — audit H6).
     */
    public function getConfigJson(): string
    {
        return (string) json_encode(
            $this->buildConfig(),
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
        );
    }

    /**
     * What this request is editing. Defaults to (and sanitizes any garbage to)
     * `template` — an unknown `mode` value must never reach the config blob or
     * the partial-loading branch below.
     */
    public function getMode(): string
    {
        $mode = (string) $this->getRequest()->getParam('mode', 'template');

        return in_array($mode, self::MODES, true) ? $mode : 'template';
    }

    /**
     * Header/footer are editable partials with a theme/file default to fall
     * back to; a plain template is not. Gates the "Reset to default" button.
     */
    public function isPartialMode(): bool
    {
        return $this->getMode() !== 'template';
    }

    /** @return array<int, array{id:int,name:string,themeId:int,themeLabel:string}> */
    public function getStoreOptions(): array
    {
        return $this->buildConfig()['stores'];
    }

    /** @return array<int, array{id:int,label:string}> */
    public function getThemeOptions(): array
    {
        return $this->buildConfig()['themes'];
    }

    public function getTemplateName(): string
    {
        return (string) ($this->buildConfig()['template']['code'] ?? '');
    }

    public function getTemplateSubject(): string
    {
        return (string) ($this->buildConfig()['template']['subject'] ?? '');
    }

    public function getTemplateText(): string
    {
        return (string) ($this->buildConfig()['template']['text'] ?? '');
    }

    public function getTemplateStyles(): string
    {
        return (string) ($this->buildConfig()['template']['styles'] ?? '');
    }

    /**
     * URL for a sidebar mode-nav link. `template` carries the current `id` (if
     * any) forward so leaving header/footer and coming back does not lose the
     * template being edited; `header`/`footer` have no `id` of their own.
     */
    public function getModeUrl(string $mode): string
    {
        $mode = in_array($mode, self::MODES, true) ? $mode : 'template';
        $params = [];

        if ($mode !== 'template') {
            $params['mode'] = $mode;
        }

        // Carry the current template id through EVERY mode link so leaving to
        // Header/Footer and returning to Template reopens the SAME template
        // (previously the header/footer pages dropped the id, so "Template" went
        // to a blank new template). Header/footer ignore the id for their own
        // content — they are global partials resolved by mode in buildTemplateData —
        // so passing it through is harmless there.
        if (($id = $this->getRequestedTemplateId()) !== null) {
            $params['id'] = $id;
        }

        return $this->getUrl('nebulaemail/editor', $params);
    }

    /**
     * Where the header's Back button returns to: the Email Templates grid — the
     * same destination the editor uses after a delete (see buildConfig()'s listUrl).
     */
    /** The shared record-search endpoint. Also consumed by the Pro block builder. */
    public function getRecordSearchUrl(): string
    {
        return $this->getUrl('nebulaemail/record/search');
    }

    /**
     * The entity type this template previews against ('order', 'invoice', …), for the record
     * picker's search.
     *
     * Resolved HERE rather than in JS. The inline picker mirrored the orig_template_code ->
     * entity type map client-side, from the `entityTypeMap` blob, "best-effort, for this search
     * query only" — a second copy of a server rule kept in step by hand. `TemplateEntityTypes`
     * already owns that mapping and Preview\Render already resolves through it; this asks the
     * same object the same question.
     *
     * Note that `buildTemplateData()` reports `entityType` as null in every branch — it never
     * resolved it, which is why the client-side mirror existed at all. The orig code is what it
     * does carry, and that is the resolver's input.
     */
    public function getRecordEntityType(): string
    {
        if ($this->recordEntityType !== null) {
            return $this->recordEntityType;
        }

        $template = $this->buildTemplateData(
            $this->getMode(),
            $this->getRequestedTemplateId(),
            $this->previewStoreList->resolveStoreId($this->getRequest()->getParam('store'))
        );
        $origCode = $template['origTemplateCode'] ?? null;

        return $this->recordEntityType = (string) $this->entityTypes->resolve(
            is_string($origCode) ? $origCode : null
        );
    }

    /**
     * What one record of {@see getRecordEntityType()} is called: the record picker heads its
     * number column with it and the trigger reads "Order 000000196 · Emma de Vries". Empty for
     * customers, whose rows are named by the customer.
     */
    public function getRecordNoun(): string
    {
        return match ($this->getRecordEntityType()) {
            'order' => (string) __('Order'),
            'invoice' => (string) __('Invoice'),
            'shipment' => (string) __('Shipment'),
            'creditmemo' => (string) __('Credit Memo'),
            default => '',
        };
    }

    public function getBackUrl(): string
    {
        return $this->getUrl('adminhtml/email_template');
    }

    /** @return array<string,mixed> */
    private function buildConfig(): array
    {
        if ($this->config !== null) {
            return $this->config;
        }

        $mode = $this->getMode();
        $themeCatalog = $this->buildThemeCatalog();

        $themeLabels = [];
        $themes = [];
        foreach ($themeCatalog as $id => $info) {
            // Store resolved-theme label: keep every theme, even a broken one, so
            // a store pointing at a fileless theme still shows its real name.
            $themeLabels[$id] = $info['label'];
            // Force-theme override: only themes that can actually render.
            if ($info['hasFiles']) {
                $themes[] = ['id' => $id, 'label' => $info['label']];
            }
        }

        $stores = $this->buildStoresConfig($themeLabels);

        // Honour the ?store= param so a header/footer partial loads THAT store's
        // content (its config is store-scoped); the shell reloads with it on
        // switch. PreviewStoreList validates the id against the real store list
        // and falls back to the default store view — never a raw request value.
        $defaultStoreId = $this->previewStoreList->resolveStoreId($this->getRequest()->getParam('store'));

        $this->config = [
            'mode' => $mode,
            // Magento\Backend\Block\Template already injects a FormKey (as $this->formKey,
            // via the Context) and exposes it through getFormKey() — reuse that instead of
            // redeclaring a same-named property, which fatals PHP (readonly redeclaring a
            // non-readonly parent property).
            'formKey' => $this->getFormKey(),
            'previewUrl' => $this->getUrl('nebulaemail/preview/render'),
            'sendTestUrl' => $this->getUrl('nebulaemail/preview/sendtest'),
            'saveUrl' => $this->getUrl('nebulaemail/template/save'),
            'resetUrl' => $this->getUrl('nebulaemail/partial/reset'),
            'deleteUrl' => $this->getUrl('nebulaemail/template/delete'),
            // The email-template grid the editor returns to after a delete.
            'listUrl' => $this->getUrl('adminhtml/email_template'),
            'recordSearchUrl' => $this->getUrl('nebulaemail/record/search'),
            'stores' => $stores,
            'themes' => $themes,
            // orig_template_code -> entity type, so the record picker resolves
            // against the same table the preview controller uses server-side.
            'entityTypeMap' => $this->entityTypes->map(),
            'template' => $this->buildTemplateData($mode, $this->getRequestedTemplateId(), $defaultStoreId),
            'initial' => [
                'storeId' => $defaultStoreId,
                'forceThemeId' => null,
                'cssMode' => 'theme',
                'customCss' => '',
                'varsMode' => 'sample',
                'recordId' => null,
            ],
        ];

        return $this->config;
    }

    /**
     * @return array<int, array{label:string, hasFiles:bool}>
     *     theme_id => {title, whether its files exist on disk (frontend themes only)}
     */
    private function buildThemeCatalog(): array
    {
        $themes = [];
        $collection = $this->themeCollectionFactory->create();
        $collection->addAreaFilter(Area::AREA_FRONTEND);

        foreach ($collection as $theme) {
            $path = $this->componentRegistrar->getPath(
                ComponentRegistrar::THEME,
                (string) $theme->getFullPath()
            );

            $themes[(int) $theme->getThemeId()] = [
                'label' => (string) ($theme->getThemeTitle() ?: $theme->getCode()),
                // A theme registered only in the DB (e.g. a leftover reg from
                // another project) has no files, so the ComponentRegistrar has no
                // path for it. Emulating such a theme throws "Required parameter
                // 'theme_dir' was not passed", so it must not be offered as a
                // force-theme override.
                'hasFiles' => $path !== null && $path !== '' && is_dir($path),
            ];
        }

        return $themes;
    }

    /**
     * @param array<int,string> $themeLabels
     * @return array<int, array{id:int,name:string,themeId:int,themeLabel:string}>
     */
    private function buildStoresConfig(array $themeLabels): array
    {
        $stores = [];

        // The shared PreviewStoreList (active views only, website-disambiguated
        // labels) — the same list the builder and design pages offer.
        foreach ($this->previewStoreList->stores() as $store) {
            $storeId = $store['id'];
            $themeId = (int) $this->scopeConfig->getValue(
                'design/theme/theme_id',
                ScopeInterface::SCOPE_STORE,
                $storeId
            );

            $stores[] = [
                'id' => $storeId,
                'name' => $store['label'],
                'themeId' => $themeId,
                // A store with no explicit override (or one pointing at a theme
                // that no longer exists) must still show something non-blank —
                // the toolbar's resolved-theme label is a correctness signal.
                'themeLabel' => $themeLabels[$themeId] ?? (string) __('Default'),
            ];
        }

        return $stores;
    }

    /**
     * @return array{
     *     templateId:int|null,code:string,subject:string,type:string,text:string,
     *     styles:string,origTemplateCode:string|null,entityType:string|null
     * }
     */
    private function buildTemplateData(string $mode, ?int $templateId, int $storeId): array
    {
        if ($mode === 'header' || $mode === 'footer') {
            // Same resolution the frontend `{{template config_path="..."}}`
            // directive uses: a DB override if the store has one configured,
            // otherwise the theme/file default — so the editor always opens on
            // what is really wired for this store, not a static stand-in.
            // PartialManager is the single owner of that resolution (Save and
            // Reset already depend on it for the write side).
            $partial = $this->partialManager->get($mode, $storeId);

            return [
                'templateId' => $partial['templateId'],
                'code' => $partial['code'],
                'subject' => $partial['subject'],
                'type' => 'html',
                'text' => $partial['text'],
                'styles' => $partial['styles'],
                'origTemplateCode' => 'design_email_' . $mode . '_template',
                'entityType' => null,
            ];
        }

        /** @var EmailTemplate $template */
        $template = $this->templateFactory->create();
        if ($templateId !== null) {
            $template->load($templateId);
        }

        $default = $templateId === null ? $this->getRequestedDefault() : null;
        if ($default !== null) {
            $this->loadDefaultText($template, $default);
        }

        $rawId = $template->getId();
        $type = ((int) $template->getTemplateType()) === (int) EmailTemplate::TYPE_TEXT ? 'text' : 'html';
        $origCode = $template->getOrigTemplateCode();

        return [
            'templateId' => is_numeric($rawId) ? (int) $rawId : null,
            'code' => (string) $template->getTemplateCode(),
            'subject' => (string) $template->getTemplateSubject(),
            'type' => $type,
            'text' => (string) $template->getTemplateText(),
            'styles' => (string) $template->getTemplateStyles(),
            'origTemplateCode' => ($origCode !== null && $origCode !== '') ? (string) $origCode : null,
            // Resolved server-side at preview time instead (Preview/Render maps
            // orig_template_code -> entity type against VarBuilderRegistry's
            // aliases), so a mismatch between the two never has anywhere to
            // hide. The editor.phtml record picker mirrors that same map
            // client-side for its own search query only.
            'entityType' => null,
        ];
    }

    /**
     * Core's default texts, offered to a template that is not saved yet.
     *
     * @return array<int, array{value: string, label: string, group: string}>
     */
    public function getDefaultTemplateOptions(): array
    {
        $options = [];
        foreach ($this->emailConfig->getAvailableTemplates() as $option) {
            $options[] = [
                'value' => (string) $option['value'],
                'label' => (string) $option['label'],
                'group' => (string) $option['group'],
            ];
        }
        usort($options, static fn (array $a, array $b): int => [$a['group'], $a['label']] <=> [$b['group'], $b['label']]);

        return $options;
    }

    public function getRequestedDefault(): ?string
    {
        $code = (string) $this->getRequest()->getParam('default');

        return in_array($code, array_column($this->getDefaultTemplateOptions(), 'value'), true) ? $code : null;
    }

    /** The same steps as core's Email\Template\DefaultTemplate controller. */
    private function loadDefaultText(EmailTemplate $template, string $code): void
    {
        $parts = $this->emailConfig->parseTemplateIdParts($code);
        if ($parts['theme']) {
            $template->setForcedTheme($parts['templateId'], $parts['theme']);
        }
        $template->setForcedArea($parts['templateId']);
        $template->loadDefault($parts['templateId']);
        // Template/Delete refuses rows carrying these two codes, so a copy must not carry them.
        if (!in_array($parts['templateId'], ['design_email_header_template', 'design_email_footer_template'], true)) {
            $template->setData('orig_template_code', $parts['templateId']);
        }
        $template->setTemplateCode((string) $this->getRequest()->getParam('name'));
    }

    private function getRequestedTemplateId(): ?int
    {
        $id = $this->getRequest()->getParam('id');

        return ($id !== null && $id !== '' && is_numeric($id)) ? (int) $id : null;
    }
}
