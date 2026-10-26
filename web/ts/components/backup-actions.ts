/**
 * `nebulaBackupActions` — creating a backup.
 *
 * Core's `backup/index/create` is an AJAX-only POST that answers with a small
 * JSON object: `redirectUrl` on success, `error` on failure. It is not a form
 * submit and it does not redirect by itself, so the page has to read the answer
 * and decide — which is also why the button has to stay disabled while it runs.
 * A system snapshot of a real store is slow, and a second click would start a
 * second backup.
 */

export interface BackupActionsConfig {
    createUrl?: string;
    formKey?: string;
    labels?: Record<string, string>;
}

interface BackupActionsState {
    open: boolean;
    type: string;
    typeLabel: string;
    supportsExcludeMedia: boolean;
    name: string;
    maintenanceMode: boolean;
    excludeMedia: boolean;
    busy: boolean;
    error: string;
    openFor(type: string, label: string, supportsExcludeMedia: boolean): void;
    close(): void;
    create(): Promise<void>;
}

export function createBackupActions(config: BackupActionsConfig = {}): BackupActionsState {
    const labels = config.labels ?? {};

    return {
        open: false,
        type: '',
        typeLabel: '',
        supportsExcludeMedia: false,
        name: '',
        maintenanceMode: false,
        excludeMedia: false,
        busy: false,
        error: '',

        openFor(type: string, label: string, supportsExcludeMedia: boolean): void {
            this.type = type;
            this.typeLabel = label;
            this.supportsExcludeMedia = supportsExcludeMedia;
            this.name = '';
            this.maintenanceMode = false;
            this.excludeMedia = false;
            this.error = '';
            this.open = true;
        },

        close(): void {
            // Never while a backup is running: closing the dialog would hide a
            // job that is still writing to disk.
            if (this.busy) return;
            this.open = false;
        },

        async create(this: BackupActionsState): Promise<void> {
            if (this.busy) return;

            this.busy = true;
            this.error = '';

            const body = new URLSearchParams({
                form_key: config.formKey ?? '',
                type: this.type,
                backup_name: this.name,
            });

            if (this.maintenanceMode) body.set('maintenance_mode', '1');
            if (this.supportsExcludeMedia && this.excludeMedia) body.set('exclude_media', '1');

            try {
                const response = await fetch(config.createUrl ?? '', {
                    method: 'POST',
                    // The controller refuses anything it does not consider AJAX.
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body,
                });
                const data = await response.json() as { redirectUrl?: string; error?: string };

                if (data.error) {
                    this.error = data.error;
                    return;
                }

                window.location.href = data.redirectUrl ?? window.location.href;
            } catch {
                this.error = labels.failed ?? '';
            } finally {
                this.busy = false;
            }
        },
    };
}

export function registerBackupActions(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaBackupActions', (config: BackupActionsConfig = {}) =>
            createBackupActions(config));
    });
}
