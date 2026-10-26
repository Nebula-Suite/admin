/**
 * `nebulaStockFields` Alpine component — advanced-inventory fieldset for
 * product edit, for the markup in `eav/snippet/stock_fields.phtml`.
 *
 * The quantity and stock status controls also post under `stock_data`, as core's form does: core drops a
 * `quantity_and_stock_status` value equal to the stored one and expects `stock_data` to carry it, so without
 * this an unchanged save stored qty 0, out of stock (Siteation/Nebula-Admin#390). Each control names its second
 * field in `data-also-posts-as`, and the model layer posts the control's current value under it on submit.
 *
 * While "Use Config" is ticked a value control is disabled, and core's form still posts the config value in it
 * (`valueFromConfig`), so the stock item stores it and unticking later shows it. The model posts it the same way.
 */

import type { NebulaModelStore } from '../../models';
import type { SerializedPair } from '../../types';

type StockFieldConfig = Record<string, unknown>;

interface ConfigBackedField {
    value?: unknown;
    useConfig?: boolean;
    configDefault?: unknown;
    /** False when the config is not one number (Min Qty in Cart per customer group). */
    configPosts?: boolean;
}

/** The fields with a "Use Config" box, by their `stock_data` post name. */
const CONFIG_BACKED: Record<string, string> = {
    manageStock: 'manage_stock',
    minQty: 'min_qty',
    minSaleQty: 'min_sale_qty',
    maxSaleQty: 'max_sale_qty',
    backorders: 'backorders',
    notifyStockQty: 'notify_stock_qty',
    enableQtyIncrements: 'enable_qty_increments',
    qtyIncrements: 'qty_increments',
};

/**
 * The config-backed fields that take their value from config right now.
 *
 * @param fields The section's field state.
 * @returns Each such field's key, post name and state.
 */
function followingConfig(fields: StockFieldConfig): Array<[string, string, ConfigBackedField]> {
    return Object.entries(CONFIG_BACKED)
        .map(([key, code]): [string, string, ConfigBackedField] => [key, code, (fields[key] ?? {}) as ConfigBackedField])
        .filter(([, , field]) => field.useConfig === true && field.configPosts !== false
            && typeof field.configDefault === 'number' && Number.isFinite(field.configDefault));
}

/**
 * The config value of every field whose "Use Config" box is ticked, as core's form posts it.
 *
 * @param fields The section's field state.
 * @returns One `product[stock_data][<code>]` pair per such field.
 */
export function configValuePairs(fields: StockFieldConfig): SerializedPair[] {
    return followingConfig(fields).map(([, code, field]) => ({
        name: 'product[stock_data][' + code + ']',
        value: String(field.configDefault),
    }));
}

const MODEL_KEY = 'section:stock_data';

interface StockFieldsState {
    showAdvanced: boolean;
    fields: StockFieldConfig;
    $el?: HTMLElement;
    init(): void;
    destroy(): void;
}

/**
 * The second name and current value of every control in `root` that declares one.
 *
 * @param root The stock section.
 * @returns One pair per control, in document order.
 */
export function stockDataPairs(root: ParentNode): SerializedPair[] {
    return [...root.querySelectorAll<HTMLInputElement | HTMLSelectElement>('[data-also-posts-as]')]
        .map((control) => ({ name: control.dataset.alsoPostsAs ?? '', value: control.value }))
        .filter((pair) => pair.name !== '');
}

/**
 * The stock section's state, and the model that posts the second names.
 *
 * @param config The advanced-inventory fields with their stored values and config defaults.
 * @returns The Alpine component object.
 */
export function createStockFields(config: StockFieldConfig = {}): StockFieldsState {
    return {
        showAdvanced: false,
        fields: config,

        init(this: StockFieldsState): void {
            const root = this.$el;
            const store = window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
            if (!root || !store) return;
            // Core shows the config value in a field while its box is ticked, and keeps it when unticked.
            followingConfig(this.fields).forEach(([, , field]) => { field.value = field.configDefault; });
            store.register(MODEL_KEY, {
                serialize: () => [...stockDataPairs(root), ...configValuePairs(this.fields)],
            });
        },

        destroy(): void {
            const store = window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
            store?.unregister(MODEL_KEY);
        },
    };
}

export function registerStockFields(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaStockFields', createStockFields);
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
