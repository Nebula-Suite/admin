import { describe, expect, it } from 'vitest';
import { createModelStore } from '../models';
import { createProductSources, ProductSourceRow, serializeSources } from '../components/catalog/product-sources';

const SELECTABLE = [
    { code: 'default', name: 'Default Source' },
    { code: 'wh2', name: 'Warehouse 2' },
    { code: 'eu', name: 'EU Depot' },
];

const row = (code: string, quantity: number): ProductSourceRow => ({
    source_code: code,
    name: code,
    quantity,
    status: 1,
    notify_stock_qty: 1,
    notify_use_default: true,
});

describe('createProductSources', () => {
    it('offers only the sources not already assigned', () => {
        const s = createProductSources({ selectable: SELECTABLE, assigned: [row('wh2', 5)] });

        expect(s.available.map((x) => x.code)).toEqual(['default', 'eu']);
    });

    it('filters the offer by name or code', () => {
        const s = createProductSources({ selectable: SELECTABLE });

        s.search = 'depot';
        expect(s.available.map((x) => x.code)).toEqual(['eu']);
        s.search = 'WH';
        expect(s.available.map((x) => x.code)).toEqual(['wh2']);
    });

    it('assigns a source empty, in stock and on the default threshold, once', () => {
        const s = createProductSources({ selectable: SELECTABLE, notifyDefault: 3 });

        s.assign('eu');
        s.assign('eu');

        expect(s.assigned).toEqual([{
            source_code: 'eu', name: 'EU Depot', quantity: 0, status: 1, notify_stock_qty: 3, notify_use_default: true,
        }]);
    });

    it('ignores a source it never offered', () => {
        const s = createProductSources({ selectable: SELECTABLE });

        s.assign('nowhere');

        expect(s.assigned).toEqual([]);
    });

    it('unassigns by position and keeps the other rows as they are', () => {
        const s = createProductSources({ selectable: SELECTABLE, assigned: [row('default', 10), row('wh2', 5)] });

        s.unassign(0);

        expect(s.assigned).toEqual([row('wh2', 5)]);
        expect(s.available.map((x) => x.code)).toEqual(['default', 'eu']);
    });

    it('posts the marker and each row as core does, and the marker alone when every row is gone', () => {
        const rows = [row('default', 10), { ...row('wh2', 5), status: 0, notify_stock_qty: 3, notify_use_default: false }];

        expect(serializeSources(rows)).toEqual([
            { name: 'nebula_sections[]', value: 'sources' },
            { name: 'sources[assigned_sources][0][source_code]', value: 'default' },
            { name: 'sources[assigned_sources][0][quantity]', value: '10' },
            { name: 'sources[assigned_sources][0][status]', value: '1' },
            { name: 'sources[assigned_sources][0][notify_stock_qty]', value: '1' },
            { name: 'sources[assigned_sources][0][notify_stock_qty_use_default]', value: '1' },
            { name: 'sources[assigned_sources][1][source_code]', value: 'wh2' },
            { name: 'sources[assigned_sources][1][quantity]', value: '5' },
            { name: 'sources[assigned_sources][1][status]', value: '0' },
            { name: 'sources[assigned_sources][1][notify_stock_qty]', value: '3' },
            { name: 'sources[assigned_sources][1][notify_stock_qty_use_default]', value: '0' },
        ]);
        expect(serializeSources([])).toEqual([{ name: 'nebula_sections[]', value: 'sources' }]);
    });

    it('posts the current rows through the model store, edits included', () => {
        const store = createModelStore();
        (window as unknown as { Alpine: unknown }).Alpine = { store: () => store };
        const s = createProductSources({ selectable: SELECTABLE, assigned: [row('default', 10)] });
        s.init();

        s.assigned[0]!.quantity = '37';
        s.assign('eu');
        const form = document.createElement('form');
        store.serializeAll(form);
        const posted = Object.fromEntries([...form.querySelectorAll<HTMLInputElement>('input')].map((i) => [i.name, i.value]));

        expect(posted['sources[assigned_sources][0][quantity]']).toBe('37');
        expect(posted['sources[assigned_sources][1][source_code]']).toBe('eu');
        expect(posted['nebula_sections[]']).toBe('sources');

        s.destroy();
        expect(store.get('section:sources')).toBeNull();
    });
});
