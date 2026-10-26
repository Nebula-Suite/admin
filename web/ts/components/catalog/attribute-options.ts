/**
 * `nebulaAttributeOptions` Alpine component — dropdown, multiselect and swatch
 * option editor on the product-attribute edit screen, for the markup in
 * `snippet/attribute_options.phtml`.
 */

import { t } from '../../i18n';
import type { NebulaModelStore } from '../../models';
import type { SerializedPair } from '../../types';

export interface AttributeOption {
    id: string | number;
    label: string;
    sort_order: number;
    is_default: boolean;
    store_labels: Record<string, string>;
    is_new: boolean;
    is_delete: boolean;
    /** Visual swatch: a `#rrggbb` colour, an uploaded image path (`/a/b/file.png`), or '' for none. */
    swatch?: string;
    /** Preview of an image swatch. */
    swatch_url?: string;
    /** Text swatch per store id; store 0 is the admin value. */
    swatch_text?: Record<string, string>;
    swatch_error?: string;
}

/** What core's swatch image upload (`swatches/iframe/show`) answers. */
interface SwatchUploadResponse {
    swatch_path?: string;
    file_path?: string;
    error?: string;
}

interface AttributeOptionsConfig {
    options?: AttributeOption[];
    inputType?: string;
    stores?: Array<{ id: number; name: string; code: string }>;
    /** Submit name of the input type field to follow live, on a new attribute whose type is not chosen yet. */
    inputField?: string | null;
    uploadUrl?: string;
    formKey?: string;
}

/** Input types whose options this editor manages. */
const OPTION_TYPES = ['select', 'multiselect', 'swatch_visual', 'swatch_text'];

/** The post names each input type's rows use, as core's Save and Swatches' EavAttribute plugin read them. */
const POST_NAMES: Record<string, { option: string; default: string }> = {
    swatch_visual: { option: 'optionvisual', default: 'defaultvisual' },
    swatch_text: { option: 'optiontext', default: 'defaulttext' },
};
const DROPDOWN_NAMES = { option: 'option', default: 'default' };

export interface AttributeOptionsState {
    options: AttributeOption[];
    inputType: string;
    stores: Array<{ id: number; name: string; code: string }>;
    nextId: number;
    uploadUrl: string;
    formKey: string;
    $el?: HTMLElement;
    readonly active: boolean;
    readonly isVisualSwatch: boolean;
    readonly isTextSwatch: boolean;
    readonly visibleOptions: AttributeOption[];
    init(): void;
    destroy(): void;
    serialize(): SerializedPair[];
    rowQuery(option: AttributeOption): string;
    setColour(option: AttributeOption, colour: string): void;
    clearSwatch(option: AttributeOption): void;
    uploadSwatch(option: AttributeOption, event: Event): Promise<void>;
    addOption(): void;
    removeOption(index: number): void;
    setDefault(index: number): void;
    initSortable(tbody: HTMLElement): void;
    applyDomOrder(tbody: ParentNode): void;
    renumber(): void;
}

/**
 * The option editor's state and actions.
 *
 * @param config Stored options, the attribute's input type and the store views.
 * @returns The Alpine component object.
 */
export function createAttributeOptions(config: AttributeOptionsConfig = {}): AttributeOptionsState {
    return {
        options: (config.options ?? []).slice(),
        inputType: config.inputType ?? 'select',
        stores: config.stores ?? [],
        nextId: 0,
        uploadUrl: config.uploadUrl ?? '',
        formKey: config.formKey ?? '',

        get active(): boolean {
            return OPTION_TYPES.includes(this.inputType);
        },

        get isVisualSwatch(): boolean {
            return this.inputType === 'swatch_visual';
        },

        get isTextSwatch(): boolean {
            return this.inputType === 'swatch_text';
        },

        init(this: AttributeOptionsState): void {
            (window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined)?.register('section:attributeOptions', this);

            const field = config.inputField;
            if (!field) return;

            // Same seam as disabledWhen: the effect re-runs when the field's model changes or registers late.
            window.Alpine?.effect?.(() => {
                const store = window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
                const model = store?.get('field:' + field) as { value?: unknown } | undefined;
                if (model) this.inputType = String(model.value ?? '');
            });
        },

        destroy(): void {
            (window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined)?.unregister('section:attributeOptions');
        },

        /**
         * One `serialized_options` pair holding a query string per row, which is how core's option
         * scripts post (Catalog `options.js`, Swatches `product-attributes.js`): Save unpacks it into the
         * request, and it keeps a long option list inside `max_input_vars`. Nothing posts while the
         * input type has no options.
         *
         * @returns {SerializedPair[]}
         */
        serialize(): SerializedPair[] {
            if (!this.active) return [];

            return [{ name: 'serialized_options', value: JSON.stringify(this.options.map((o) => this.rowQuery(o))) }];
        },

        /**
         * The fields core's form posts for one row, in its names.
         *
         * @param {AttributeOption} option
         * @returns {string} The row as a query string.
         */
        rowQuery(option: AttributeOption): string {
            const names = POST_NAMES[this.inputType] ?? DROPDOWN_NAMES;
            const id = String(option.id);
            const row = new URLSearchParams();

            row.append(names.option + '[order][' + id + ']', String(option.sort_order));
            if (option.is_default) row.append(names.default + '[]', id);
            if (this.isVisualSwatch) row.append('swatchvisual[value][' + id + ']', option.swatch ?? '');

            const storeIds = ['0', ...this.stores.map((s) => String(s.id))];
            storeIds.forEach((storeId) => {
                if (this.isTextSwatch) {
                    row.append('swatchtext[value][' + id + '][' + storeId + ']', option.swatch_text?.[storeId] ?? '');
                }
                const label = storeId === '0' ? option.label : (option.store_labels[storeId] ?? '');
                row.append(names.option + '[value][' + id + '][' + storeId + ']', label);
            });

            row.append(names.option + '[delete][' + id + ']', option.is_delete ? '1' : '');

            return row.toString();
        },

        /**
         * @param {AttributeOption} option
         * @param {string} colour `#rrggbb` from the colour input.
         */
        setColour(option: AttributeOption, colour: string): void {
            option.swatch = colour;
            option.swatch_url = '';
            option.swatch_error = '';
        },

        /**
         * @param {AttributeOption} option
         */
        clearSwatch(option: AttributeOption): void {
            option.swatch = '';
            option.swatch_url = '';
            option.swatch_error = '';
        },

        /**
         * Upload an image through core's swatch upload, which stores it and answers with its path.
         *
         * @param {AttributeOption} option
         * @param {Event} event The file input's change.
         */
        async uploadSwatch(option: AttributeOption, event: Event): Promise<void> {
            const input = event.target as HTMLInputElement;
            const file = input.files?.[0];
            if (!file) return;

            const body = new FormData();
            body.append('datafile', file);
            body.append('form_key', this.formKey);
            option.swatch_error = '';

            try {
                const response = await fetch(this.uploadUrl, { method: 'POST', body, credentials: 'same-origin' });
                const result = (response.ok ? await response.json() : {}) as SwatchUploadResponse;
                if (!result.file_path) {
                    option.swatch_error = result.error || t('The upload failed.');
                    return;
                }
                option.swatch = result.file_path;
                option.swatch_url = (result.swatch_path ?? '') + result.file_path;
            } catch {
                option.swatch_error = t('The upload failed. Check your connection and try again.');
            } finally {
                input.value = '';
            }
        },

        addOption(): void {
            this.options.push({
                id: 'option_' + String(this.nextId++),
                label: '',
                sort_order: 0,
                is_default: false,
                store_labels: {},
                is_new: true,
                is_delete: false,
                swatch: '',
                swatch_url: '',
                swatch_text: {},
            });
            this.renumber();
        },

        removeOption(index: number): void {
            const opt = this.options[index];
            if (!opt) return;
            if (opt.is_new) {
                this.options.splice(index, 1);
            } else {
                opt.is_delete = true;
            }
            this.renumber();
        },

        setDefault(index: number): void {
            const opt = this.options[index];
            if (!opt) return;
            if (this.inputType !== 'multiselect') {
                this.options.forEach((o, i) => { o.is_default = (i === index); });
            } else {
                opt.is_default = !opt.is_default;
            }
        },

        get visibleOptions(): AttributeOption[] {
            return this.options.filter((o) => !o.is_delete);
        },

        /**
         * Drag to reorder. The rows are an `x-for` over `options`, so the model has to change,
         * or Alpine reconciles Sortable's DOM move straight back out.
         *
         * @param tbody The rows' tbody.
         */
        initSortable(tbody: HTMLElement): void {
            if (typeof window.Sortable === 'undefined') return;
            window.Sortable.create(tbody, {
                handle: '.nebula-array-drag-handle',
                draggable: 'tr',
                filter: '[data-option-deleted="1"]',
                animation: 150,
                ghostClass: 'opacity-30',
                onEnd: () => { this.applyDomOrder(tbody); },
            });
        },

        /**
         * Reorder `options` to match the rows, read back by option id. A DOM index is not an index into
         * `options`, because a removed but unsaved option keeps its hidden row.
         *
         * @param tbody The rows' tbody.
         */
        applyDomOrder(tbody: ParentNode): void {
            const byId = new Map(this.options.map((o) => [String(o.id), o]));
            const ordered: AttributeOption[] = [];

            tbody.querySelectorAll<HTMLElement>('tr[data-option-id]').forEach((row) => {
                const id = row.getAttribute('data-option-id') ?? '';
                const option = byId.get(id);
                if (option && !option.is_delete) {
                    ordered.push(option);
                    byId.delete(id);
                }
            });

            // Whatever the rows did not account for keeps its place at the end: options staged for deletion,
            // and anything rendered outside this tbody.
            const remainder = this.options.filter((o) => byId.has(String(o.id)));
            this.options = ordered.concat(remainder);
            this.renumber();
        },

        /** Positions are 1-based and contiguous over the options that will still exist after the save. */
        renumber(): void {
            let position = 1;
            this.options.forEach((o) => {
                if (!o.is_delete) o.sort_order = position++;
            });
        },
    };
}

export function registerAttributeOptions(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaAttributeOptions', createAttributeOptions);
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
