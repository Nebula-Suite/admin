/**
 * nebulaCustomOptions — custom options wizard for product edit.
 *
 * Also installs the catalog product-edit accessibility shim that
 * backfills `aria-label` + `title` on icon-only buttons.
 */

import './catalog-accessibility';
import { createModal } from '../modal';
import type { NebulaModelStore } from '../models';
import type { ModalState, SerializedPair } from '../types';
import { t } from '../i18n';

interface OptionValue {
    option_type_id: string | number | null;
    title: string;
    price: string | number;
    price_type: string;
    sku: string;
    sort_order: number;
}

interface CustomOption {
    option_id: string | number | null;
    title: string;
    type: string;
    is_require: number | boolean;
    sort_order: number;
    price: string | number;
    price_type: string;
    sku: string;
    max_characters: string | number;
    file_extension: string;
    values: OptionValue[];
}

interface CustomOptionsConfig {
    existingOptions?: CustomOption[];
    productSku?: string;
    messages?: Record<string, string>;
}

/** One SKU fragment in the wizard that another option on this product already uses. */
interface SkuClash {
    sku: string;
    option: string;
}

interface CustomOptionsState extends ModalState {
    options: CustomOption[];
    messages: Record<string, string>;
    editIndex: number | null;
    selectedType: string;
    optionTitle: string;
    optionRequired: boolean;
    optionPrice: string | number;
    optionPriceType: string;
    optionSku: string;
    optionMaxChars: string | number;
    optionFileExt: string;
    optionValues: OptionValue[];
    productSku: string;
    init(): void;
    destroy(): void;
    readonly isSelectType: boolean;
    readonly skuSuggestions: string[];
    readonly skuClashes: SkuClash[];
    readonly skuWarning: string;
    skuExample(fragment: string): string;
    readonly valuesSkuExample: string;
    _validateOptionValues(): { valid: boolean; message: string };
    readonly canSave: boolean;
    readonly validationMessage: string;
    readonly typeLabel: string;
    typeLabelFor(type: string): string;
    typeIconFor(type: string): string;
    openWizard(editIdx?: number): void;
    resetWizard(): void;
    selectType(type: string): void;
    addValue(): void;
    removeValue(idx: number): void;
    saveOption(): void;
    removeOption(idx: number): Promise<void>;
    removeOptionValue(optIdx: number, valueIdx: number): void;
    serialize(): SerializedPair[];
}

/*
 * `AbstractType::getOptionSku()` hardcodes this. A value SKU is joined to the product's
 * own with it at order time, and a multi-select joins its selected values with it too,
 * so the fragment an admin types is never the whole SKU of anything.
 */
const SKU_DELIMITER = '-';

const TYPE_LABELS: Record<string, string> = {
    field: 'Text Field',
    area: 'Text Area',
    drop_down: 'Dropdown',
    radio: 'Radio Buttons',
    checkbox: 'Checkboxes',
    multiple: 'Multiple Select',
    file: 'File Upload',
    date: 'Date',
    date_time: 'Date & Time',
    time: 'Time',
};

const TYPE_ICONS: Record<string, string> = {
    field: '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25H12" />',
    area: '<path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />',
    drop_down: '<path stroke-linecap="round" stroke-linejoin="round" d="M8.25 15 12 18.75 15.75 15m-7.5-6L12 5.25 15.75 9" />',
    radio: '<path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />',
    checkbox: '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />',
    multiple: '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 0 1 0 3.75H5.625a1.875 1.875 0 0 1 0-3.75Z" />',
    file: '<path stroke-linecap="round" stroke-linejoin="round" d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13" />',
    date: '<path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />',
    date_time: '<path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z" />',
    time: '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />',
};

export function createCustomOptions(config: CustomOptionsConfig): CustomOptionsState {
    const modalMixin = createModal({
        size: 'lg',
        steps: ['Select Type', 'Configure'],
        onClose(this: ModalState): void {
            const self = this as unknown as CustomOptionsState;
            self.resetWizard();
            self.editIndex = null;
        },
    });

    const state: CustomOptionsState = {
        ...modalMixin,
        options: config.existingOptions ?? [],
        messages: config.messages ?? {},
        editIndex: null,

        selectedType: '',
        optionTitle: '',
        optionRequired: true,
        optionPrice: '',
        optionPriceType: 'fixed',
        optionSku: '',
        optionMaxChars: '',
        optionFileExt: '',
        optionValues: [],
        productSku: config.productSku ?? '',

        init(this: CustomOptionsState): void {
            const models = window.Alpine.store('nebulaModels') as NebulaModelStore | undefined;
            if (models) models.register('section:customOptions', this);
        },

        destroy(): void {
            const models = window.Alpine.store('nebulaModels') as NebulaModelStore | undefined;
            if (models) models.unregister('section:customOptions');
        },

        get isSelectType(): boolean {
            return ['drop_down', 'radio', 'checkbox', 'multiple'].includes(this.selectedType);
        },

        /*
         * Fragments already recorded elsewhere on this product, offered through a
         * `<datalist>` on every SKU field. The option being edited is skipped because
         * its own values are in the wizard rather than in `options`, and they are added
         * back from `optionValues` so a second row can reuse what the first one typed.
         */
        get skuSuggestions(): string[] {
            const found = new Set<string>();

            this.options.forEach((opt, i) => {
                if (i === this.editIndex) return;
                if (opt.sku) found.add(String(opt.sku).trim());
                (opt.values ?? []).forEach((val) => {
                    if (val.sku) found.add(String(val.sku).trim());
                });
            });
            this.optionValues.forEach((val) => {
                if (val.sku) found.add(String(val.sku).trim());
            });

            found.delete('');

            return [...found].sort();
        },

        /*
         * The same fragment on two options is legal and orders as `SKU-RED-RED` when both
         * are chosen, so this warns rather than blocking the way a duplicate WITHIN one
         * option does: there, two choices would compose to the same SKU and one of them
         * can never be told apart, which is a mistake with no reading that makes it right.
         */
        get skuClashes(): SkuClash[] {
            const mine = this.isSelectType
                ? this.optionValues.map((val) => (val.sku ? String(val.sku).trim() : ''))
                : [this.optionSku.trim()];
            const wanted = new Set(mine.filter((sku) => sku !== ''));
            const clashes: SkuClash[] = [];

            wanted.forEach((sku) => {
                const owner = this.options.find((opt, i) => {
                    if (i === this.editIndex) return false;
                    if (opt.sku && String(opt.sku).trim() === sku) return true;
                    return (opt.values ?? []).some((val) => val.sku && String(val.sku).trim() === sku);
                });
                if (owner) clashes.push({ sku, option: owner.title });
            });

            return clashes;
        },

        get skuWarning(): string {
            const clashes = this.skuClashes;
            if (clashes.length === 0) return '';

            return clashes
                .map((clash) =>
                    (this.messages['skuInUse'] ?? t('%1 is also used by the option %2.'))
                        .replace('%1', clash.sku)
                        .replace('%2', clash.option),
                )
                .join(' ');
        },

        /*
         * The product's SKU is read live off the form's own field rather than only from the
         * server, so the example is right on a product being created, where there is nothing
         * saved to render. With no fragment typed yet it falls back to a sample one, since
         * the point of the line is the shape of the result.
         */
        skuExample(this: CustomOptionsState, fragment: string): string {
            const field = document.querySelector<HTMLInputElement>('#nebula-eav-sku');
            const base = (field?.value || this.productSku || '').trim()
                || this.messages['skuSampleBase']
                || 'SKU';
            const suffix = (fragment || '').trim()
                || this.messages['skuSampleFragment']
                || 'RED';

            return base + SKU_DELIMITER + suffix;
        },

        get valuesSkuExample(): string {
            const first = this.optionValues.find((val) => val.sku && String(val.sku).trim() !== '');

            return this.skuExample(first ? String(first.sku) : '');
        },

        _validateOptionValues(this: CustomOptionsState): { valid: boolean; message: string } {
            if (!this.optionTitle.trim()) {
                return {
                    valid: false,
                    message: this.messages['titleRequired'] ?? t('Option title is required'),
                };
            }
            if (this.isSelectType) {
                const validValues = this.optionValues.filter(
                    (v) => v.title && v.title.trim().length > 0,
                );
                if (validValues.length === 0) {
                    return {
                        valid: false,
                        message: this.messages['addValue'] ?? t('Add at least one value with a title'),
                    };
                }
                const skus = validValues
                    .map((v) => (v.sku ? v.sku.trim() : ''))
                    .filter((s) => s !== '');
                if (skus.length !== new Set(skus).size) {
                    return {
                        valid: false,
                        message: this.messages['uniqueSkus'] ?? t('Value SKUs must be unique'),
                    };
                }
            }
            return { valid: true, message: '' };
        },

        get canSave(): boolean {
            return this._validateOptionValues().valid;
        },

        get validationMessage(): string {
            return this._validateOptionValues().message;
        },

        get typeLabel(): string {
            return TYPE_LABELS[this.selectedType] ?? this.selectedType;
        },

        typeLabelFor(type: string): string {
            return TYPE_LABELS[type] ?? type;
        },

        typeIconFor(type: string): string {
            return (
                '<svg width="20" height="20" class="nebula-icon-accent flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">' +
                (TYPE_ICONS[type] ?? '') +
                '</svg>'
            );
        },

        openWizard(this: CustomOptionsState, editIdx?: number): void {
            this.editIndex = editIdx !== undefined ? editIdx : null;
            if (this.editIndex !== null) {
                const opt = this.options[this.editIndex];
                if (!opt) {
                    this.resetWizard();
                    this.openModal();
                    return;
                }
                this.selectedType = opt.type;
                this.optionTitle = opt.title;
                this.optionRequired = Boolean(opt.is_require);
                this.optionPrice = opt.price;
                this.optionPriceType = opt.price_type || 'fixed';
                this.optionSku = opt.sku || '';
                this.optionMaxChars = opt.max_characters || '';
                this.optionFileExt = opt.file_extension || '';
                this.optionValues = opt.values
                    ? (JSON.parse(JSON.stringify(opt.values)) as OptionValue[])
                    : [];
                this.openModal();
                this.modalStep = 1;
            } else {
                this.resetWizard();
                this.openModal();
            }
        },

        resetWizard(this: CustomOptionsState): void {
            this.selectedType = '';
            this.optionTitle = '';
            this.optionRequired = true;
            this.optionPrice = '';
            this.optionPriceType = 'fixed';
            this.optionSku = '';
            this.optionMaxChars = '';
            this.optionFileExt = '';
            this.optionValues = [];
        },

        selectType(this: CustomOptionsState, type: string): void {
            this.selectedType = type;
            if (this.isSelectType && this.optionValues.length === 0) {
                this.addValue();
            }
            this.modalStep = 1;
        },

        addValue(this: CustomOptionsState): void {
            this.optionValues.push({
                option_type_id: null,
                title: '',
                price: '',
                price_type: 'fixed',
                sku: '',
                sort_order: this.optionValues.length + 1,
            });
        },

        removeValue(this: CustomOptionsState, idx: number): void {
            this.optionValues.splice(idx, 1);
        },

        saveOption(this: CustomOptionsState): void {
            const existing = this.editIndex !== null ? this.options[this.editIndex] : null;
            const opt: CustomOption = {
                option_id: existing ? existing.option_id ?? null : null,
                title: this.optionTitle,
                type: this.selectedType,
                is_require: this.optionRequired ? 1 : 0,
                sort_order: existing ? existing.sort_order : this.options.length + 1,
                price: this.isSelectType ? '' : this.optionPrice,
                price_type: this.isSelectType ? '' : this.optionPriceType,
                sku: this.isSelectType ? '' : this.optionSku,
                max_characters: this.optionMaxChars,
                file_extension: this.optionFileExt,
                values: this.isSelectType
                    ? (JSON.parse(JSON.stringify(this.optionValues)) as OptionValue[])
                    : [],
            };
            if (this.editIndex !== null) {
                this.options[this.editIndex] = opt;
            } else {
                this.options.push(opt);
            }
            this.closeModal();
        },

        /*
         * Confirmed only for an option that exists on the record.
         *
         * Nothing here is destroyed until the product is saved — the card writes to the same
         * buffered array `serialize()` reads — so a dialog on an option added a moment ago is
         * friction on a change that undoes itself by not saving. An option with an `option_id`
         * is the case where Save means losing it and every value under it.
         */
        async removeOption(this: CustomOptionsState, idx: number): Promise<void> {
            const opt = this.options[idx];
            if (!opt) return;
            if (opt.option_id && !(await window.Nebula?.confirm?.({
                title: t('Delete this option?'),
                message: t('It is removed from the product when you save.'),
                danger: true,
                confirmText: t('Delete option'),
            }))) {
                return;
            }
            this.options.splice(idx, 1);
        },

        /*
         * Same edit the wizard's removeValue makes, against the card's own copy of the list, so
         * it serializes identically and needs no separate bookkeeping. Not confirmed: one row is
         * cheap to put back, and the wizard has never confirmed it either.
         */
        removeOptionValue(this: CustomOptionsState, optIdx: number, valueIdx: number): void {
            const opt = this.options[optIdx];
            if (!opt || !opt.values) return;
            opt.values.splice(valueIdx, 1);
        },

        serialize(this: CustomOptionsState): SerializedPair[] {
            const pairs: SerializedPair[] = [];
            for (let i = 0; i < this.options.length; i++) {
                const opt = this.options[i];
                if (!opt) continue;
                const prefix = 'product[options][' + String(i) + ']';
                if (opt.option_id) {
                    pairs.push({ name: prefix + '[option_id]', value: opt.option_id });
                }
                pairs.push({ name: prefix + '[title]', value: opt.title });
                pairs.push({ name: prefix + '[type]', value: opt.type });
                pairs.push({
                    name: prefix + '[is_require]',
                    value: typeof opt.is_require === 'boolean' ? (opt.is_require ? 1 : 0) : opt.is_require,
                });
                pairs.push({ name: prefix + '[sort_order]', value: i + 1 });
                pairs.push({ name: prefix + '[price]', value: opt.price || '' });
                pairs.push({ name: prefix + '[price_type]', value: opt.price_type || 'fixed' });
                pairs.push({ name: prefix + '[sku]', value: opt.sku || '' });
                pairs.push({ name: prefix + '[max_characters]', value: opt.max_characters || '' });
                pairs.push({ name: prefix + '[file_extension]', value: opt.file_extension || '' });
                pairs.push({ name: prefix + '[is_delete]', value: '0' });
                pairs.push({ name: prefix + '[previous_type]', value: opt.type });
                pairs.push({ name: prefix + '[previous_group]', value: '' });
                const values = opt.values ?? [];
                for (let vi = 0; vi < values.length; vi++) {
                    const val = values[vi];
                    if (!val) continue;
                    const vprefix = prefix + '[values][' + String(vi) + ']';
                    if (val.option_type_id) {
                        pairs.push({ name: vprefix + '[option_type_id]', value: val.option_type_id });
                    }
                    pairs.push({ name: vprefix + '[title]', value: val.title });
                    pairs.push({ name: vprefix + '[price]', value: val.price || '0' });
                    pairs.push({ name: vprefix + '[price_type]', value: val.price_type || 'fixed' });
                    pairs.push({ name: vprefix + '[sku]', value: val.sku || '' });
                    pairs.push({ name: vprefix + '[sort_order]', value: vi + 1 });
                    pairs.push({ name: vprefix + '[is_delete]', value: '0' });
                }
            }
            pairs.push({ name: 'affect_product_custom_options', value: '1' });
            return pairs;
        },
    };

    return state;
}

function register(): void {
    window.Alpine.data('nebulaCustomOptions', (config: CustomOptionsConfig) =>
        createCustomOptions(config),
    );
}

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
