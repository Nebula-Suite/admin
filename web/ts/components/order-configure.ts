/**
 * The order-create Configure dialog's rules, kept apart from Alpine so they can be tested.
 *
 * The server describes each product as sections (`ProductConfiguration`); the admin's choices are held in a
 * draft; and the draft is posted as core's own add-to-cart fields under the picker row's index, so the quote reads
 * them as it reads a storefront add: `super_attribute`, `bundle_option`, `bundle_option_qty`, `super_group`,
 * `links` and `options`.
 */

import { t } from '../i18n';

export interface ConfigurableSection {
    kind: 'configurable';
    attributes: { id: string; label: string; values: { id: string; label: string }[] }[];
    variants: { values: Record<string, string>; salable: boolean }[];
}

export interface BundleSelection {
    id: string;
    name: string;
    sku: string;
    price: string;
    qty: number;
    canChangeQty: boolean;
    isDefault: boolean;
    salable: boolean;
}

export interface BundleSection {
    kind: 'bundle';
    options: { id: string; title: string; input: string; required: boolean; selections: BundleSelection[] }[];
}

export interface GroupedSection {
    kind: 'grouped';
    children: { id: string; name: string; sku: string; price: string; qty: number; salable: boolean }[];
}

export interface DownloadableSection {
    kind: 'downloadable';
    title: string;
    links: { id: string; title: string; price: string }[];
}

export interface CustomOption {
    id: string;
    title: string;
    type: string;
    required: boolean;
    maxCharacters: number;
    price: string;
    values: { id: string; title: string; price: string }[];
}

export interface CustomOptionsSection {
    kind: 'custom_options';
    options: CustomOption[];
    time24h: boolean;
}

export type ConfigureSection =
    | ConfigurableSection
    | BundleSection
    | GroupedSection
    | DownloadableSection
    | CustomOptionsSection;

export interface ConfigureProduct {
    id: string;
    name: string;
    sku: string;
    type: string;
    sections: ConfigureSection[];
}

/** What the admin has chosen so far for one product. */
export interface ConfigureDraft {
    /** attribute id → value id */
    superAttribute: Record<string, string>;
    /** bundle option id → selection ids */
    bundleOption: Record<string, string[]>;
    /** bundle option id → quantity */
    bundleQty: Record<string, number>;
    /** grouped child id → quantity */
    groupedQty: Record<string, number>;
    links: string[];
    /** custom option id → text, value id, or value ids; a date is 'YYYY-MM-DD', a time 'HH:MM', both joined by 'T' */
    options: Record<string, string | string[]>;
}

const MULTI_BUNDLE_INPUTS = ['checkbox', 'multi'];
const MULTI_OPTION_TYPES = ['checkbox', 'multiple'];
const DATE_OPTION_TYPES = ['date', 'date_time', 'time'];

/**
 * @param {string} input a bundle option's input type
 * @returns {boolean} true when the option takes several selections
 */
export function isMultiBundleInput(input: string): boolean {
    return MULTI_BUNDLE_INPUTS.includes(input);
}

/**
 * @param {string} type a custom option's type
 * @returns {boolean} true when the option takes several values
 */
export function isMultiOptionType(type: string): boolean {
    return MULTI_OPTION_TYPES.includes(type);
}

/**
 * @param {ConfigureProduct} product
 * @returns {boolean} true when the product cannot go on the order without the dialog
 */
export function needsConfiguration(product: ConfigureProduct): boolean {
    return product.sections.length > 0;
}

/**
 * The draft a product starts from: the bundle's default selections and quantities, and each grouped child's
 * pre-filled quantity, as core pre-fills them on the storefront.
 *
 * @param {ConfigureProduct} product
 * @returns {ConfigureDraft}
 */
export function initialDraft(product: ConfigureProduct): ConfigureDraft {
    const draft: ConfigureDraft = { superAttribute: {}, bundleOption: {}, bundleQty: {}, groupedQty: {}, links: [], options: {} };
    product.sections.forEach((section) => {
        if (section.kind === 'bundle') {
            section.options.forEach((option) => {
                const defaults = option.selections.filter((s) => s.isDefault && s.salable);
                const picked = isMultiBundleInput(option.input) ? defaults : defaults.slice(0, 1);
                draft.bundleOption[option.id] = picked.map((s) => s.id);
                draft.bundleQty[option.id] = picked[0]?.qty || 1;
            });
        }
        if (section.kind === 'grouped') {
            section.children.forEach((child) => {
                draft.groupedQty[child.id] = child.salable ? child.qty : 0;
            });
        }
    });

    return draft;
}

/** A stored buy request, as core keeps it on a quote item (`getBuyRequest()`). */
export type BuyRequest = Record<string, unknown>;

/**
 * The values of a buy request field that may be a list, a keyed object or a scalar, as strings.
 *
 * @param {unknown} value
 * @returns {string[]}
 */
function listOf(value: unknown): string[] {
    if (value === undefined || value === null || value === '') return [];
    if (Array.isArray(value)) return value.map(String);
    if (typeof value === 'object') return Object.values(value as Record<string, unknown>).map(String);
    return [String(value)];
}

/**
 * A stored date option as the draft holds it: 'YYYY-MM-DD', 'HH:MM', or both joined by 'T'. Core keeps
 * `date_internal` ('Y-m-d H:i:s') once it has validated the option, and the posted parts before that.
 *
 * @param {string} type the option's type
 * @param {Record<string, unknown>} stored
 * @returns {string}
 */
function storedDate(type: string, stored: Record<string, unknown>): string {
    const pad = (n: unknown): string => String(n ?? '').padStart(2, '0');
    let date = '';
    let time = '';
    const internal = typeof stored['date_internal'] === 'string' ? stored['date_internal'] : '';
    if (internal !== '') {
        [date = '', time = ''] = internal.split(' ');
        time = time.slice(0, 5);
    } else {
        if (stored['year'] !== undefined) date = `${String(stored['year'])}-${pad(stored['month'])}-${pad(stored['day'])}`;
        if (stored['hour'] !== undefined) {
            let hour = Number(stored['hour']);
            if (stored['day_part'] === 'pm' && hour < 12) hour += 12;
            if (stored['day_part'] === 'am' && hour === 12) hour = 0;
            time = `${pad(hour)}:${pad(stored['minute'])}`;
        }
    }
    if (type === 'date') return date;
    if (type === 'time') return time;

    return date !== '' && time !== '' ? `${date}T${time}` : date;
}

/**
 * The draft a line already in a cart opens on: its stored choices over the product's defaults, so an untouched
 * dialog posts back what the line holds.
 *
 * @param {ConfigureProduct} product
 * @param {BuyRequest} buyRequest
 * @returns {ConfigureDraft}
 */
export function draftFromBuyRequest(product: ConfigureProduct, buyRequest: BuyRequest): ConfigureDraft {
    const draft = initialDraft(product);
    const keyed = (field: string): Record<string, unknown> => {
        const value = buyRequest[field];
        return value !== null && typeof value === 'object' ? (value as Record<string, unknown>) : {};
    };

    product.sections.forEach((section) => {
        if (section.kind === 'configurable') {
            Object.entries(keyed('super_attribute')).forEach(([id, value]) => {
                draft.superAttribute[id] = String(value);
            });
        }
        if (section.kind === 'bundle') {
            const options = keyed('bundle_option');
            const quantities = keyed('bundle_option_qty');
            section.options.forEach((option) => {
                if (!(option.id in options)) return;
                draft.bundleOption[option.id] = listOf(options[option.id]).filter((id) => id !== '');
                if (quantities[option.id] !== undefined) draft.bundleQty[option.id] = Number(quantities[option.id]) || 1;
            });
        }
        if (section.kind === 'downloadable') {
            draft.links = listOf(buyRequest['links']);
        }
        if (section.kind === 'custom_options') {
            const stored = keyed('options');
            section.options.forEach((option) => {
                const value = stored[option.id];
                if (value === undefined || value === null || option.type === 'file') return;
                if (DATE_OPTION_TYPES.includes(option.type) && typeof value === 'object' && !Array.isArray(value)) {
                    draft.options[option.id] = storedDate(option.type, value as Record<string, unknown>);
                } else if (isMultiOptionType(option.type)) {
                    draft.options[option.id] = listOf(value);
                } else {
                    draft.options[option.id] = String(value);
                }
            });
        }
    });

    return draft;
}

/**
 * The fields that keep a line's stored uploads. The dialog cannot upload, and core drops a file option's upload
 * on update unless `options_<id>_file_action` says `save_old`, or refuses the line when the option is required.
 *
 * @param {ConfigureProduct} product
 * @param {BuyRequest} buyRequest the line's stored buy request
 * @returns {Record<string, string>} field name → value
 */
export function keptFileFields(product: ConfigureProduct, buyRequest: BuyRequest): Record<string, string> {
    const stored = buyRequest['options'];
    const options = stored !== null && typeof stored === 'object' ? (stored as Record<string, unknown>) : {};
    const fields: Record<string, string> = {};
    product.sections.forEach((section) => {
        if (section.kind !== 'custom_options') return;
        section.options.forEach((option) => {
            const upload = options[option.id];
            if (option.type === 'file' && upload !== null && typeof upload === 'object') {
                fields[`options_${option.id}_file_action`] = 'save_old';
            }
        });
    });

    return fields;
}

/**
 * Values of one attribute that some salable variant has, given what is chosen for the other attributes.
 *
 * @param {ConfigurableSection} section
 * @param {Record<string, string>} chosen
 * @param {string} attributeId
 * @returns {string[]} value ids
 */
export function availableValues(section: ConfigurableSection, chosen: Record<string, string>, attributeId: string): string[] {
    const available = new Set<string>();
    section.variants.forEach((variant) => {
        if (!variant.salable) return;
        const fits = Object.entries(chosen).every(([id, value]) => id === attributeId || value === '' || variant.values[id] === value);
        if (fits) available.add(variant.values[attributeId] ?? '');
    });

    return section.attributes.find((a) => a.id === attributeId)?.values.map((v) => v.id).filter((id) => available.has(id)) ?? [];
}

/**
 * @param {ConfigureProduct} product
 * @param {ConfigureDraft} draft
 * @returns {string[]} what still stops the product going on the order, in words
 */
export function draftErrors(product: ConfigureProduct, draft: ConfigureDraft): string[] {
    const errors: string[] = [];
    product.sections.forEach((section) => {
        if (section.kind === 'configurable') {
            section.attributes.forEach((attribute) => {
                if (!draft.superAttribute[attribute.id]) errors.push(t('Choose a value for %1.', attribute.label));
            });
            const complete = section.attributes.every((a) => draft.superAttribute[a.id]);
            const exists = section.variants.some(
                (v) => v.salable && section.attributes.every((a) => v.values[a.id] === draft.superAttribute[a.id]),
            );
            if (complete && !exists) errors.push(t('This combination is not available.'));
        }
        if (section.kind === 'bundle') {
            section.options.forEach((option) => {
                if (option.required && (draft.bundleOption[option.id] ?? []).length === 0) {
                    errors.push(t('Choose a product for %1.', option.title));
                }
            });
        }
        if (section.kind === 'grouped' && !Object.values(draft.groupedQty).some((qty) => qty > 0)) {
            errors.push(t('Enter a quantity for at least one product.'));
        }
        if (section.kind === 'downloadable' && draft.links.length === 0) {
            errors.push(t('Choose at least one link.'));
        }
        if (section.kind === 'custom_options') {
            section.options.forEach((option) => {
                const value = draft.options[option.id];
                const empty = value === undefined || value === '' || (Array.isArray(value) && value.length === 0);
                if (option.type === 'file' && option.required) {
                    errors.push(t('%1 takes a file, which cannot be attached from the order screen.', option.title));
                } else if (option.required && empty) {
                    errors.push(t('Fill in %1.', option.title));
                }
                if (option.maxCharacters > 0 && typeof value === 'string' && value.length > option.maxCharacters) {
                    errors.push(t('%1 takes at most %2 characters.', option.title, option.maxCharacters));
                }
            });
        }
    });

    return errors;
}

/**
 * A date or time option as core's date type reads it: year, month and day, and hour and minute, with the hour on a
 * 12-hour clock plus `day_part` when the store uses one.
 *
 * @param {string} value 'YYYY-MM-DD', 'HH:MM', or both joined by 'T'
 * @param {boolean} time24h
 * @returns {Record<string, string>} field → value
 */
export function dateParts(value: string, time24h: boolean): Record<string, string> {
    const parts: Record<string, string> = {};
    const date = /(\d{4})-(\d{2})-(\d{2})/.exec(value);
    if (date) {
        parts['year'] = String(Number(date[1]));
        parts['month'] = String(Number(date[2]));
        parts['day'] = String(Number(date[3]));
    }
    const time = /(\d{2}):(\d{2})/.exec(value.includes('T') ? value.split('T')[1] ?? '' : value);
    if (time) {
        const hour = Number(time[1]);
        parts['minute'] = String(Number(time[2]));
        if (time24h) {
            parts['hour'] = String(hour);
        } else {
            parts['hour'] = String(hour % 12 === 0 ? 12 : hour % 12);
            parts['day_part'] = hour < 12 ? 'am' : 'pm';
        }
    }

    return parts;
}

/**
 * The draft as core's add-to-cart fields, under the picker row it belongs to.
 *
 * @param {ConfigureProduct} product
 * @param {ConfigureDraft} draft
 * @param {string} row the picker's item index
 * @returns {Record<string, string>} field name → value
 */
export function buyRequestFields(product: ConfigureProduct, draft: ConfigureDraft, row: string): Record<string, string> {
    return buyRequestFieldsUnder(product, draft, `item[${row}]`);
}

/**
 * The draft as core's add-to-cart fields, nested under `base`, or at the top level when `base` is empty, as core's
 * cart update reads them.
 *
 * @param {ConfigureProduct} product
 * @param {ConfigureDraft} draft
 * @param {string} base
 * @returns {Record<string, string>} field name → value
 */
export function buyRequestFieldsUnder(product: ConfigureProduct, draft: ConfigureDraft, base: string): Record<string, string> {
    const name = (key: string, ...rest: string[]): string =>
        (base === '' ? key : `${base}[${key}]`) + rest.map((part) => `[${part}]`).join('');
    const fields: Record<string, string> = {};
    product.sections.forEach((section) => {
        if (section.kind === 'configurable') {
            section.attributes.forEach((a) => {
                fields[name('super_attribute', a.id)] = draft.superAttribute[a.id] ?? '';
            });
        }
        if (section.kind === 'bundle') {
            section.options.forEach((option) => {
                const picked = draft.bundleOption[option.id] ?? [];
                if (isMultiBundleInput(option.input)) {
                    picked.forEach((id, i) => {
                        fields[name('bundle_option', option.id, String(i))] = id;
                    });
                } else if (picked[0] !== undefined) {
                    fields[name('bundle_option', option.id)] = picked[0];
                    fields[name('bundle_option_qty', option.id)] = String(draft.bundleQty[option.id] ?? 1);
                }
            });
        }
        if (section.kind === 'grouped') {
            section.children.forEach((child) => {
                fields[name('super_group', child.id)] = String(draft.groupedQty[child.id] ?? 0);
            });
        }
        if (section.kind === 'downloadable') {
            draft.links.forEach((id, i) => {
                fields[name('links', String(i))] = id;
            });
        }
        if (section.kind === 'custom_options') {
            section.options.forEach((option) => {
                const value = draft.options[option.id];
                if (value === undefined || value === '' || option.type === 'file') return;
                if (Array.isArray(value)) {
                    value.forEach((id, i) => {
                        fields[name('options', option.id, String(i))] = id;
                    });
                } else if (DATE_OPTION_TYPES.includes(option.type)) {
                    Object.entries(dateParts(value, section.time24h)).forEach(([part, v]) => {
                        fields[name('options', option.id, part)] = v;
                    });
                } else {
                    fields[name('options', option.id)] = value;
                }
            });
        }
    });

    return fields;
}
