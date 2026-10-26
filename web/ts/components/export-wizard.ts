/**
 * `nebulaExportWizard` — the Export page's entity → attributes → download flow.
 *
 * Core fetches a rendered legacy grid and injects its HTML; this fetches the
 * attribute list as JSON and the page renders the rows, because the rows are
 * attributes and the cells are filter inputs rather than data.
 *
 * The submit deliberately keeps core's shape: `adminhtml/export/export` reads
 * the entity and the file format out of the *route*, not the body, so the form
 * action is rebuilt per submit. Posting them as ordinary fields would reach a
 * controller that ignores them.
 */

export interface ExportFilter {
    id: string;
    code: string;
    label: string;
    type: 'select' | 'multiselect' | 'input' | 'date' | 'number' | string;
    options: Array<{ value: string; label: string }>;
}

export interface ExportWizardConfig {
    filtersUrl?: string;
    exportUrl?: string;
    fields?: { filterGroup?: string; skip?: string; enclosure?: string };
    labels?: Record<string, string>;
}

interface ExportWizardState {
    entity: string;
    fileFormat: string;
    enclosure: boolean;
    loading: boolean;
    error: string;
    filters: ExportFilter[];
    onEntityChange(): Promise<void>;
    submit(): void;
    filterName(filter: ExportFilter): string;
    $refs?: Record<string, HTMLElement>;
}

/**
 * Core builds `.../export/entity/<e>/file_format/<f>[/fields_enclosure/1]` by
 * appending to the form action. Rebuilt here rather than string-concatenated at
 * the call site so the trailing-slash rule lives in one place.
 */
export function buildExportUrl(base: string, entity: string, format: string, enclosure: boolean): string {
    const root = base.endsWith('/') ? base : base + '/';
    let url = `${root}entity/${encodeURIComponent(entity)}/file_format/${encodeURIComponent(format)}`;

    if (enclosure) {
        url += '/fields_enclosure/1';
    }

    return url;
}

export function createExportWizard(config: ExportWizardConfig = {}): ExportWizardState {
    const labels = config.labels ?? {};
    const fields = config.fields ?? {};
    const group = fields.filterGroup ?? 'export_filter';

    return {
        entity: '',
        fileFormat: '',
        enclosure: false,
        loading: false,
        error: '',
        filters: [],

        async onEntityChange(this: ExportWizardState): Promise<void> {
            this.filters = [];
            this.error = '';

            if (!this.entity) return;

            this.loading = true;

            try {
                const url = `${config.filtersUrl}?entity=${encodeURIComponent(this.entity)}`;
                const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await response.json() as { filters?: ExportFilter[]; error?: string };

                if (data.error) {
                    this.error = data.error;
                    return;
                }

                this.filters = data.filters ?? [];
            } catch {
                this.error = labels.failed ?? '';
            } finally {
                this.loading = false;
            }
        },

        /** `export_filter[<code>]`, and `[]` on top for the multi-value types. */
        filterName(filter: ExportFilter): string {
            const multi = filter.type === 'multiselect' || filter.type === 'date' || filter.type === 'number';

            return `${group}[${filter.code}]` + (multi ? '[]' : '');
        },

        submit(this: ExportWizardState): void {
            const form = this.$refs?.form as HTMLFormElement | undefined;
            if (!form || !this.entity || !this.fileFormat) return;

            form.action = buildExportUrl(
                config.exportUrl ?? '',
                this.entity,
                this.fileFormat,
                this.enclosure
            );
            form.submit();
        },
    };
}

export function registerExportWizard(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaExportWizard', (config: ExportWizardConfig = {}) =>
            createExportWizard(config));
    });
}
