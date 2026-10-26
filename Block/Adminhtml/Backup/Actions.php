<?php

declare(strict_types=1);

namespace Nebula\System\Block\Adminhtml\Backup;

use Magento\Backup\Helper\Data as BackupHelper;
use Magento\Framework\Backup\Factory;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/**
 * The Create-backup controls above the Backups grid.
 *
 * Core puts three buttons in the page toolbar and a dialog behind each, driven
 * by a global `backup` object and prototype.js. This is the same three buttons
 * and the same POST — `backup/index/create` with `type`, `backup_name`,
 * `maintenance_mode` and, for a system snapshot, `exclude_media`.
 *
 * Rollback is deliberately absent. Core offers it as a row action, it restores
 * the database over the live one, and it is gated on the admin's own password —
 * so it is not a button this theme can offer responsibly without a considered
 * confirm flow, and it is written up rather than half-built.
 */
class Actions extends Template
{
    public function __construct(
        Context $context,
        private readonly BackupHelper $backupHelper,
        private readonly FormKey $formKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->setTemplate('Nebula_System::backup/actions.phtml');
    }

    /**
     * The backup kinds this page offers, in the order core lists them.
     *
     * `nomedia` is not offered as a button: core reaches it by ticking
     * "exclude media" on a system snapshot, and the controller maps that to the
     * type itself. Offering both would be two routes to one outcome.
     *
     * @return array<int, array{type: string, label: string, excludeMedia: bool}>
     */
    public function getBackupTypes(): array
    {
        return [
            [
                'type' => Factory::TYPE_SYSTEM_SNAPSHOT,
                'label' => (string) __('System Backup'),
                'excludeMedia' => true,
            ],
            [
                'type' => Factory::TYPE_MEDIA,
                'label' => (string) __('Database and Media Backup'),
                'excludeMedia' => false,
            ],
            [
                'type' => Factory::TYPE_DB,
                'label' => (string) __('Database Backup'),
                'excludeMedia' => false,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getActionsConfig(): array
    {
        return [
            'createUrl' => $this->getUrl('backup/index/create'),
            'formKey' => $this->formKey->getFormKey(),
            'labels' => [
                'working' => (string) __('Creating the backup. This can take a while…'),
                'failed' => (string) __('The backup could not be created.'),
            ],
        ];
    }

    /**
     * Core warns that a rollback needs this on; the same warning belongs on the
     * create dialog, since that is where the option is.
     */
    public function isMaintenanceModeSuggested(): bool
    {
        return true;
    }

    public function getFormKeyValue(): string
    {
        return $this->formKey->getFormKey();
    }

    /**
     * Whether the admin may roll a backup back. Used only to explain the
     * absence of the control, never to gate a destructive action — the
     * controller checks this itself.
     */
    public function isRollbackAllowed(): bool
    {
        return $this->backupHelper->isRollbackAllowed();
    }
}
