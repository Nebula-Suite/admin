/**
 * `nebulaImportWizard` — the Import page's two-step handshake.
 *
 * Core drives this page with a global `varienImport` object that posts the form
 * into a hidden iframe and lets the response call back into the parent window.
 * The response is still that shape — a `<script>` calling
 * `top.varienImport.postToFrameComplete({...})` with a JSON of DOM instructions
 * (show/hide/innerHTML/value) — because the controllers are core's and this
 * conversion does not touch them. So the JSON is read out of the response text
 * rather than pretended away, and only the parts that mean something are acted
 * on:
 *
 *   - `innerHTML.import_validation_messages` — the rendered messages block
 *   - `value._import_ids` / `value._import_history_id` — what the start POST
 *     has to carry, which is the whole reason validate and import are two steps
 *
 * The one thing deliberately dropped is core's Import button, which arrives
 * inside that messages HTML with an inline `onclick="varienImport.startImport"`.
 * There is no `varienImport` here, so it is stripped and the page offers its own
 * button instead — driven by whether the validate step actually produced ids.
 */

export interface ImportWizardConfig {
    validateUrl?: string;
    startUrl?: string;
    sampleUrlTemplate?: string;
    formKey?: string;
    behaviours?: Record<string, { options: Array<{ value: string; label: string }>; notes: Record<string, string> }>;
    fields?: { file?: string; importIds?: string; historyId?: string };
    labels?: Record<string, string>;
}

interface ImportWizardState {
    entity: string;
    behavior: string;
    busy: boolean;
    busyLabel: string;
    resultHtml: string;
    canImport: boolean;
    imported: boolean;
    behaviorOptions: Array<{ value: string; label: string }>;
    behaviorNote: string;
    sampleUrl: string;
    init(): void;
    onEntityChange(): void;
    onBehaviorChange(): void;
    checkData(): Promise<void>;
    startImport(): Promise<void>;
    $refs?: Record<string, HTMLElement>;
}

/** Pull the response JSON out of `top.varienImport.postToFrameComplete({...});`. */
export function extractResponse(html: string): Record<string, unknown> | null {
    const start = html.indexOf('postToFrameComplete(');
    if (start === -1) return null;

    const from = html.indexOf('{', start);
    if (from === -1) return null;

    // Walk to the matching brace rather than regexing: the payload contains
    // rendered HTML, which contains braces of its own.
    let depth = 0;
    for (let i = from; i < html.length; i++) {
        if (html[i] === '{') depth++;
        else if (html[i] === '}') {
            depth--;
            if (depth === 0) {
                try {
                    return JSON.parse(html.slice(from, i + 1)) as Record<string, unknown>;
                } catch {
                    return null;
                }
            }
        }
    }

    return null;
}

/** Core's Import button carries an inline handler for an object we do not have. */
export function stripCoreImportButton(html: string): string {
    return html.replace(/<button[^>]*varienImport\.startImport[^>]*>[\s\S]*?<\/button>/gi, '');
}

export function createImportWizard(config: ImportWizardConfig = {}): ImportWizardState {
    const labels = config.labels ?? {};
    const behaviours = config.behaviours ?? {};
    const fields = config.fields ?? {};

    /** Post the whole form, plus whatever the previous step handed back. */
    async function post(this: ImportWizardState, url: string, extra: Record<string, string>): Promise<void> {
        const form = this.$refs?.form as HTMLFormElement | undefined;
        if (!form) return;

        const body = new FormData(form);
        for (const [name, value] of Object.entries(extra)) body.set(name, value);

        const response = await fetch(url, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body,
        });
        const parsed = extractResponse(await response.text());

        if (!parsed) {
            this.resultHtml = `<p class="nebula-alert nebula-alert--error">${labels.invalidResponse ?? ''}</p>`;
            this.canImport = false;
            return;
        }

        const inner = (parsed.innerHTML ?? {}) as Record<string, string>;
        const values = (parsed.value ?? {}) as Record<string, unknown>;

        this.resultHtml = stripCoreImportButton(inner.import_validation_messages ?? '');

        const idsField = fields.importIds ?? '_import_ids';
        const historyField = fields.historyId ?? '_import_history_id';
        const ids = values[idsField];

        if (ids !== undefined) {
            setHidden(form, idsField, Array.isArray(ids) ? ids.join(',') : String(ids));
        }
        if (values[historyField] !== undefined) {
            setHidden(form, historyField, String(values[historyField]));
        }

        // Only a check that produced ids leaves something to import.
        this.canImport = ids !== undefined && (!Array.isArray(ids) || ids.length > 0);
    }

    function setHidden(form: HTMLFormElement, name: string, value: string): void {
        let input = form.querySelector<HTMLInputElement>(`input[name="${name}"]`);
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            form.appendChild(input);
        }
        input.value = value;
    }

    return {
        entity: '',
        behavior: '',
        busy: false,
        busyLabel: '',
        resultHtml: '',
        canImport: false,
        imported: false,
        behaviorOptions: [],
        behaviorNote: '',
        sampleUrl: '',

        init(): void {
            this.onEntityChange();
        },

        onEntityChange(): void {
            const entry = behaviours[this.entity];
            this.behaviorOptions = entry?.options ?? [];
            this.behavior = this.behaviorOptions[0]?.value ?? '';
            this.sampleUrl = this.entity && config.sampleUrlTemplate
                ? config.sampleUrlTemplate.replace('--entity--', this.entity)
                : '';
            // A new entity invalidates whatever the last check concluded.
            this.canImport = false;
            this.imported = false;
            this.resultHtml = '';
            this.onBehaviorChange();
        },

        onBehaviorChange(): void {
            this.behaviorNote = behaviours[this.entity]?.notes?.[this.behavior] ?? '';
            this.canImport = false;
        },

        async checkData(this: ImportWizardState): Promise<void> {
            const form = this.$refs?.form as HTMLFormElement | undefined;
            const file = form?.querySelector<HTMLInputElement>(`input[name="${fields.file ?? 'import_file'}"]`);

            if (!file?.files?.length) {
                this.resultHtml = `<p class="nebula-alert nebula-alert--error">${labels.noFile ?? ''}</p>`;
                return;
            }

            this.busy = true;
            this.busyLabel = labels.checking ?? '';
            this.imported = false;

            try {
                await post.call(this, config.validateUrl ?? '', {});
            } finally {
                this.busy = false;
            }
        },

        async startImport(this: ImportWizardState): Promise<void> {
            this.busy = true;
            this.busyLabel = labels.importing ?? '';

            try {
                await post.call(this, config.startUrl ?? '', {});
                this.canImport = false;
                this.imported = true;
            } finally {
                this.busy = false;
            }
        },
    };
}

export function registerImportWizard(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaImportWizard', (config: ImportWizardConfig = {}) =>
            createImportWizard(config));
    });
}
