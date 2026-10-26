<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Partial;

use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory as ConfigDataCollectionFactory;
use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Email\Model\Template;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\TemplateTypesInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use Throwable;

/**
 * Reads, saves and resets the header/footer email partials.
 *
 * Header/footer are edited exactly like a template, but they are not rows a
 * merchant creates from the grid: they are a *config-selected* override of a
 * file/theme default (@see \Magento\Email\etc\email_templates.xml), resolved
 * through `design/email/header_template` / `design/email/footer_template` at
 * store scope — the same mechanism as System Configuration > Design >
 * Transactional Emails, just editable in place instead of via a dropdown.
 */
class PartialManager
{
    private const WHICH_HEADER = 'header';
    private const WHICH_FOOTER = 'footer';

    public function __construct(
        private readonly TemplateFactory $templateFactory,
        private readonly TemplateResource $templateResource,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly WriterInterface $configWriter,
        private readonly ConfigDataCollectionFactory $configDataCollectionFactory
    ) {
    }

    /**
     * Current header/footer content: the DB override configured for this
     * store, or the theme/file default when none is configured.
     *
     * @return array{code: string, subject: string, text: string, styles: string, templateId: int|null}
     */
    public function get(string $which, int $storeId): array
    {
        $this->assertWhich($which);

        $overrideId = $this->currentOverrideId($which, $storeId);
        if ($overrideId !== null) {
            /** @var Template $template */
            $template = $this->templateFactory->create();
            $template->load($overrideId);

            if ($template->getId()) {
                return [
                    'code' => (string) $template->getTemplateCode(),
                    'subject' => (string) $template->getTemplateSubject(),
                    'text' => (string) $template->getTemplateText(),
                    'styles' => (string) $template->getTemplateStyles(),
                    'templateId' => (int) $template->getId(),
                ];
            }
        }

        return $this->defaultContent($which, $storeId);
    }

    /**
     * Create/update the DB override for this store and point
     * `design/email/{which}_template` at it.
     *
     * @return int The (new or updated) override template's id.
     */
    public function save(string $which, int $storeId, string $text, string $styles): int
    {
        $this->assertWhich($which);

        // ONLY this exact scope's own override may be edited in place. Reading the
        // effective (inherited) value would load the parent scope's row and rewrite
        // it — so saving "for store 3" would silently mutate the global default that
        // every other store inherits. Store overrides always get their own row.
        $overrideId = $this->exactOverrideId($which, $storeId);

        /** @var Template $template */
        $template = $this->templateFactory->create();
        if ($overrideId !== null) {
            $template->load($overrideId);
        }

        if (!$this->isOwnedRow($template, $which, $storeId)) {
            // Nothing owned at this scope yet (or the pointer targets a merchant's
            // own template we must not overwrite). A row carrying our EXACT
            // per-store code may still exist unassigned — left behind when a
            // Brand & chrome force-save or a System Configuration change repointed
            // design/email/*_template elsewhere. Reuse it (mirroring
            // ChromeWriter::upsertOverride()): blindly creating a second row with
            // the same code trips Template::beforeSave()'s checkCodeUsage()
            // ("Duplicate Of Template Name") on every save, dead-locking the
            // Design page until the row is deleted by hand. Only a row whose
            // template_code matches our managed per-store code exactly is ever
            // reused — a merchant's own template can never be captured this way.
            $template = $this->templateFactory->create();
            $this->templateResource->load($template, $this->overrideCode($which, $storeId), 'template_code');

            if (!$template->getId()) {
                // No reusable row either: start a fresh, explicitly-owned one.
                $template->setTemplateCode($this->overrideCode($which, $storeId));
                $template->setTemplateType(TemplateTypesInterface::TYPE_HTML);
                $template->setTemplateSubject($this->defaultLabel($which));
            }
        }

        $template->setOrigTemplateCode($this->origTemplateCode($which));
        $template->setTemplateText($text);
        $template->setTemplateStyles($styles);

        $this->templateResource->save($template);

        $templateId = (int) $template->getId();
        $this->writeConfig($which, $storeId, (string) $templateId);

        return $templateId;
    }

    /**
     * Revert `design/email/{which}_template` to the inherited/theme default for
     * this exact scope, and remove the override row THIS scope owns. Never deletes
     * an inherited row or a merchant's own config-selected template.
     */
    public function reset(string $which, int $storeId): void
    {
        $this->assertWhich($which);

        $overrideId = $this->exactOverrideId($which, $storeId);

        // Only remove THIS scope's own config pointer; an inherited value keeps working.
        $this->deleteConfig($which, $storeId);

        if ($overrideId === null) {
            return;
        }

        /** @var Template $template */
        $template = $this->templateFactory->create();
        $template->load($overrideId);

        // Delete only the per-store row this manager created for this exact scope —
        // never an inherited/shared row (a merchant copy can share orig_template_code,
        // so match the per-store code too).
        if ($this->isOwnedRow($template, $which, $storeId)) {
            $this->templateResource->delete($template);
        }
    }

    /** Whether $template is the override row this manager owns for this exact scope. */
    private function isOwnedRow(Template $template, string $which, int $storeId): bool
    {
        return (bool) $template->getId()
            && (string) $template->getTemplateCode() === $this->overrideCode($which, $storeId)
            && (string) $template->getOrigTemplateCode() === $this->origTemplateCode($which);
    }

    /**
     * The template id configured at THIS EXACT scope (no inheritance), or null.
     * `ScopeConfigInterface::getValue` returns the merged/effective value, which
     * would report a parent scope's override as if it were this store's own — the
     * exact bug that let a store save/reset corrupt the inherited default. Read the
     * `core_config_data` row for this precise (scope, scope_id) instead.
     */
    private function exactOverrideId(string $which, int $storeId): ?int
    {
        $scope = $storeId > 0 ? ScopeInterface::SCOPE_STORES : ScopeConfigInterface::SCOPE_TYPE_DEFAULT;
        $scopeId = $storeId > 0 ? $storeId : 0;

        $collection = $this->configDataCollectionFactory->create();
        $collection->addFieldToFilter('path', $this->configPath($which));
        $collection->addFieldToFilter('scope', $scope);
        $collection->addFieldToFilter('scope_id', $scopeId);
        $collection->setPageSize(1);

        $value = $collection->getFirstItem()->getData('value');

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * The numeric template id `design/email/{which}_template` currently
     * resolves to at this store, or null when it is unset/pointing at the
     * (non-numeric) file-default template code.
     */
    private function currentOverrideId(string $which, int $storeId): ?int
    {
        $value = $storeId > 0
            ? $this->scopeConfig->getValue($this->configPath($which), ScopeInterface::SCOPE_STORE, $storeId)
            : $this->scopeConfig->getValue($this->configPath($which), ScopeConfigInterface::SCOPE_TYPE_DEFAULT);

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @return array{code: string, subject: string, text: string, styles: string, templateId: null}
     */
    private function defaultContent(string $which, int $storeId): array
    {
        $origTemplateCode = $this->origTemplateCode($which);

        /** @var Template $template */
        $template = $this->templateFactory->create();

        try {
            // Resolve the file default against the target store's own theme
            // (not the admin's), same as the live preview renderer.
            $template->emulateDesign($storeId);
            $template->loadDefault($origTemplateCode);
        } catch (Throwable) {
            return [
                'code' => $origTemplateCode,
                'subject' => '',
                'text' => '',
                'styles' => '',
                'templateId' => null,
            ];
        } finally {
            $template->revertDesign();
        }

        return [
            'code' => $origTemplateCode,
            'subject' => (string) $template->getTemplateSubject(),
            'text' => (string) $template->getTemplateText(),
            'styles' => (string) $template->getTemplateStyles(),
            'templateId' => null,
        ];
    }

    private function writeConfig(string $which, int $storeId, string $value): void
    {
        if ($storeId > 0) {
            $this->configWriter->save($this->configPath($which), $value, ScopeInterface::SCOPE_STORES, $storeId);
        } else {
            $this->configWriter->save($this->configPath($which), $value, ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0);
        }
    }

    private function deleteConfig(string $which, int $storeId): void
    {
        if ($storeId > 0) {
            $this->configWriter->delete($this->configPath($which), ScopeInterface::SCOPE_STORES, $storeId);
        } else {
            $this->configWriter->delete($this->configPath($which), ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0);
        }
    }

    private function overrideCode(string $which, int $storeId): string
    {
        return $this->origTemplateCode($which) . '_store_' . $storeId;
    }

    private function defaultLabel(string $which): string
    {
        return $which === self::WHICH_HEADER ? 'Header' : 'Footer';
    }

    private function origTemplateCode(string $which): string
    {
        return 'design_email_' . $which . '_template';
    }

    private function configPath(string $which): string
    {
        return 'design/email/' . $which . '_template';
    }

    private function assertWhich(string $which): void
    {
        if (!in_array($which, [self::WHICH_HEADER, self::WHICH_FOOTER], true)) {
            throw new LocalizedException(__('Invalid partial "%1". Expected "header" or "footer".', $which));
        }
    }
}
