import { beforeEach, describe, expect, it, vi } from 'vitest';
import { buildExportUrl, createExportWizard } from '../components/export-wizard';
import type { ExportFilter } from '../components/export-wizard';

/**
 * `adminhtml/export/export` reads the entity and the file format out of the
 * route, not the body. A conversion that posted them as ordinary fields would
 * reach a controller that ignores them, so the URL shape is the thing worth
 * pinning down.
 */
describe('buildExportUrl', () => {
    it('puts entity and format in the path', () => {
        expect(buildExportUrl('/admin/export/export/', 'catalog_product', 'csv', false))
            .toBe('/admin/export/export/entity/catalog_product/file_format/csv');
    });

    it('adds the trailing slash core relies on when it is missing', () => {
        expect(buildExportUrl('/admin/export/export', 'customer', 'csv', false))
            .toBe('/admin/export/export/entity/customer/file_format/csv');
    });

    it('appends fields_enclosure only when it is on', () => {
        expect(buildExportUrl('/e/', 'a', 'csv', true)).toBe('/e/entity/a/file_format/csv/fields_enclosure/1');
        expect(buildExportUrl('/e/', 'a', 'csv', false)).toBe('/e/entity/a/file_format/csv');
    });

    it('escapes what it puts in the path', () => {
        expect(buildExportUrl('/e/', 'a b', 'c/d', false)).toBe('/e/entity/a%20b/file_format/c%2Fd');
    });
});

describe('createExportWizard', () => {
    const filter = (over: Partial<ExportFilter>): ExportFilter =>
        ({ id: '1', code: 'sku', label: 'SKU', type: 'input', options: [], ...over });

    beforeEach(() => {
        vi.unstubAllGlobals();
    });

    /**
     * Core's filter element is `export_filter[<code>]`, and the types that hold
     * more than one value post as an array.
     */
    it('names a single-value filter without brackets', () => {
        const w = createExportWizard({ fields: { filterGroup: 'export_filter' } });

        expect(w.filterName(filter({ type: 'input' }))).toBe('export_filter[sku]');
        expect(w.filterName(filter({ type: 'select' }))).toBe('export_filter[sku]');
    });

    it('names a multi-value filter as an array', () => {
        const w = createExportWizard({ fields: { filterGroup: 'export_filter' } });

        expect(w.filterName(filter({ type: 'multiselect' }))).toBe('export_filter[sku][]');
        expect(w.filterName(filter({ type: 'date' }))).toBe('export_filter[sku][]');
        expect(w.filterName(filter({ type: 'number' }))).toBe('export_filter[sku][]');
    });

    it('loads the attributes for the chosen entity', async () => {
        const fetchMock = vi.fn().mockResolvedValue({
            json: () => Promise.resolve({ filters: [filter({ code: 'color', type: 'select' })] }),
        });
        vi.stubGlobal('fetch', fetchMock);

        const w = createExportWizard({ filtersUrl: '/filters' });
        w.entity = 'catalog_product';
        await w.onEntityChange();

        expect(fetchMock.mock.calls[0]?.[0]).toBe('/filters?entity=catalog_product');
        expect(w.filters).toHaveLength(1);
        expect(w.loading).toBe(false);
    });

    it('surfaces an error the server reports rather than showing a stale list', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
            json: () => Promise.resolve({ error: 'No such entity' }),
        }));

        const w = createExportWizard({ filtersUrl: '/filters' });
        w.filters = [filter({})];
        w.entity = 'nope';
        await w.onEntityChange();

        expect(w.error).toBe('No such entity');
        expect(w.filters).toEqual([]);
    });

    it('clears the list when the entity is cleared, without asking the server', async () => {
        const fetchMock = vi.fn();
        vi.stubGlobal('fetch', fetchMock);

        const w = createExportWizard({ filtersUrl: '/filters' });
        w.filters = [filter({})];
        w.entity = '';
        await w.onEntityChange();

        expect(w.filters).toEqual([]);
        expect(fetchMock).not.toHaveBeenCalled();
    });
});
