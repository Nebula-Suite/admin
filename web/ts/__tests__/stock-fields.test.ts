/**
 * The stock section posts its quantity and status under `stock_data` too (Siteation/Nebula-Admin#390).
 *
 * Core drops an unchanged `quantity_and_stock_status` value and reads `stock_data` instead, so a save that left
 * the quantity alone stored 0. The visible controls name their second field; the component's model posts it.
 */

import { afterEach, describe, expect, it } from 'vitest';
import { createModelStore } from '../models';
import { configValuePairs, createStockFields, stockDataPairs } from '../components/catalog/stock-fields';

function section(): HTMLElement {
    const root = document.createElement('div');
    root.innerHTML = `
        <input name="product[quantity_and_stock_status][qty]" data-also-posts-as="product[stock_data][qty]" value="64">
        <select name="product[quantity_and_stock_status][is_in_stock]" data-also-posts-as="product[stock_data][is_in_stock]">
            <option value="1" selected>In Stock</option><option value="0">Out of Stock</option>
        </select>
        <input name="product[stock_data][min_qty]" value="0">`;
    document.body.appendChild(root);

    return root;
}

describe('stock section second names', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('posts each declaring control under its second name with its current value', () => {
        const root = section();
        (root.querySelector('input') as HTMLInputElement).value = '12';
        (root.querySelector('select') as HTMLSelectElement).value = '0';

        expect(stockDataPairs(root)).toEqual([
            { name: 'product[stock_data][qty]', value: '12' },
            { name: 'product[stock_data][is_in_stock]', value: '0' },
        ]);
    });

    it('registers the pairs with the model store, so they reach the submitted form', () => {
        const root = section();
        const store = createModelStore();
        (window as unknown as { Alpine: unknown }).Alpine = { store: () => store };

        const component = createStockFields({}) as ReturnType<typeof createStockFields> & { $el?: HTMLElement };
        component.$el = root;
        component.init();

        const form = document.createElement('form');
        store.serializeAll(form);
        const posted = [...form.querySelectorAll<HTMLInputElement>('input')].map((i) => [i.name, i.value]);

        expect(posted).toEqual([
            ['product[stock_data][qty]', '64'],
            ['product[stock_data][is_in_stock]', '1'],
        ]);

        component.destroy();
        expect(store.get('section:stock_data')).toBeNull();
    });
});

describe('fields that use config', () => {
    afterEach(() => {
        document.body.innerHTML = '';
        delete (window as unknown as { Alpine?: unknown }).Alpine;
    });

    /**
     * Core's form posts the config value of a field whose "Use Config" box is ticked (`valueFromConfig`), so the
     * stock item stores it and unticking later shows it. Nebula's disabled inputs posted nothing, and a new
     * product stored max_sale_qty 0 instead of the configured 777 (Siteation/Nebula-Admin#424).
     */
    it('posts the config value of each field that uses config, and nothing for one that does not', () => {
        expect(configValuePairs({
            maxSaleQty: { value: 10000, useConfig: true, configDefault: 777 },
            backorders: { value: 0, useConfig: true, configDefault: 1 },
            minQty: { value: 5, useConfig: false, configDefault: 3 },
            isQtyDecimal: { value: 0 },
        })).toEqual([
            { name: 'product[stock_data][max_sale_qty]', value: '777' },
            { name: 'product[stock_data][backorders]', value: '1' },
        ]);
    });

    it('posts no Min Qty in Cart while it is configured per customer group', () => {
        expect(configValuePairs({ minSaleQty: { value: 1, useConfig: true, configDefault: 0, configPosts: false } })).toEqual([]);
    });

    it('shows the config value in a field that uses config, so unticking starts from it as in core', () => {
        const store = createModelStore();
        (window as unknown as { Alpine: unknown }).Alpine = { store: () => store };
        const fields = { maxSaleQty: { value: 10000, useConfig: true, configDefault: 777 }, minQty: { value: 5, useConfig: false, configDefault: 3 } };
        const component = createStockFields(fields) as ReturnType<typeof createStockFields> & { $el?: HTMLElement };
        component.$el = section();
        component.init();

        expect(fields.maxSaleQty.value).toBe(777);
        expect(fields.minQty.value).toBe(5);

        const form = document.createElement('form');
        store.serializeAll(form);
        expect([...form.querySelectorAll<HTMLInputElement>('input')].map((i) => [i.name, i.value]))
            .toContainEqual(['product[stock_data][max_sale_qty]', '777']);
    });
});
