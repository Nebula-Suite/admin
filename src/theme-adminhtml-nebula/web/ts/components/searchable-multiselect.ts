/**
 * `nebulaMultiselect` Alpine component — searchable multi-select with a
 * compact inline dropdown and a full-browse modal. Extracted from the
 * inline `<script>` in
 * `NebulaComponent/view/adminhtml/templates/snippet/searchable_multiselect.phtml`.
 *
 * Its values post through the snippet's own inputs, so its model only validates: a required multiselect
 * attribute refuses a save with nothing selected, as core's product form does.
 */

import type { NebulaModelStore } from '../models';

interface MultiselectOption {
    value: string | number;
    label: string;
    path?: string;
}

interface MultiselectConfig {
    fieldName?: string;
    options?: MultiselectOption[];
    selected?: Array<string | number>;
    label?: string;
    required?: boolean;
}

interface MultiselectModelState {
    fieldName: string;
    label: string;
    required: boolean;
    selectedValues: string[];
    $el?: HTMLElement;
}

/**
 * Whether the selection may be saved; says why beside the field when not.
 *
 * @param {MultiselectModelState} state The component's state.
 * @returns {boolean}
 */
export function validateSelection(state: MultiselectModelState): boolean {
    const root = state.$el;
    // "Use Default Value" at a store view makes the field inert; the default is what applies then.
    if (!state.required || !root || root.closest('[inert]')) return true;

    const message = window.Nebula?.validateValue?.(state.selectedValues, { required: true, label: state.label }) ?? null;
    if (message) {
        window.Nebula?.setFieldError?.(root, message);
        return false;
    }
    window.Nebula?.clearFieldError?.(root);

    return true;
}

export function registerSearchableMultiselect(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaMultiselect', (config: MultiselectConfig = {}) => ({
            fieldName: config.fieldName ?? '',
            allOptions: config.options ?? [],
            selectedValues: (config.selected ?? []).map(String),
            label: config.label ?? 'Select Options',
            required: config.required === true,
            search: '',
            showDropdown: false,
            modalOpen: false,
            modalSearchTerm: '',

            get inlineFilteredOptions(): MultiselectOption[] {
                if (!this.search) return [];
                const term = this.search.toLowerCase();
                return this.allOptions
                    .filter((o) => (o.label ?? '').toLowerCase().includes(term)
                        || (o.path ?? '').toLowerCase().includes(term))
                    .slice(0, 50);
            },

            get modalFilteredOptions(): MultiselectOption[] {
                if (!this.modalSearchTerm) return this.allOptions;
                const term = this.modalSearchTerm.toLowerCase();
                return this.allOptions.filter((o) => (o.label ?? '').toLowerCase().includes(term)
                    || (o.path ?? '').toLowerCase().includes(term));
            },

            get selectedItems(): MultiselectOption[] {
                return this.selectedValues
                    .map((v) => this.allOptions.find((o) => String(o.value) === String(v)))
                    .filter((o): o is MultiselectOption => o !== undefined);
            },

            isSelected(value: string | number): boolean {
                return this.selectedValues.includes(String(value));
            },

            toggle(value: string | number): void {
                const key = String(value);
                if (this.isSelected(key)) {
                    this.selectedValues = this.selectedValues.filter((v) => v !== key);
                } else {
                    this.selectedValues.push(key);
                }
            },

            selectAll(): void {
                this.modalFilteredOptions.forEach((opt) => {
                    const v = String(opt.value);
                    if (!this.isSelected(v)) this.selectedValues.push(v);
                });
            },

            deselectAll(): void {
                const visible = this.modalFilteredOptions.map((o) => String(o.value));
                this.selectedValues = this.selectedValues.filter((v) => !visible.includes(v));
            },

            init(this: MultiselectModelState): void {
                if (!this.fieldName) return;
                const models = window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
                // Posts nothing: the snippet's own inputs carry the values.
                models?.register('multiselect:' + this.fieldName, { serialize: () => [], validate: () => validateSelection(this) });
            },

            destroy(this: MultiselectModelState): void {
                const models = window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
                models?.unregister('multiselect:' + this.fieldName);
            },

            openModal(): void {
                this.modalSearchTerm = '';
                this.modalOpen = true;
                this.$nextTick(() => {
                    const input = this.$refs.modalSearch as HTMLInputElement | undefined;
                    input?.focus();
                });
            },
        }));
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
