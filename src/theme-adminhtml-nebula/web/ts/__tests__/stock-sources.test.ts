import { describe, expect, it } from 'vitest';
import { createStockSources } from '../components/stock-sources';

const SELECTABLE = [
    { code: 'a', name: 'Depot A' },
    { code: 'b', name: 'Depot B' },
    { code: 'c', name: 'Warehouse C' },
];

describe('createStockSources', () => {
    it('offers every selectable source that is not already assigned', () => {
        const s = createStockSources({
            selectable: SELECTABLE,
            assigned: [{ source_code: 'b', name: 'Depot B' }],
        });

        expect(s.available.map((x) => x.code)).toEqual(['a', 'c']);
    });

    it('filters the picker by code or name', () => {
        const s = createStockSources({ selectable: SELECTABLE });

        s.search = 'warehouse';
        expect(s.available.map((x) => x.code)).toEqual(['c']);

        s.search = 'b';
        expect(s.available.map((x) => x.code)).toEqual(['b']);
    });

    it('assigns to the end of the list and never twice', () => {
        const s = createStockSources({ selectable: SELECTABLE });

        s.assign('c');
        s.assign('a');
        s.assign('c');

        expect(s.assigned.map((x) => x.source_code)).toEqual(['c', 'a']);
    });

    it('ignores an assign for a source it was never offered', () => {
        const s = createStockSources({ selectable: SELECTABLE });

        s.assign('default');

        expect(s.assigned).toEqual([]);
    });

    // Position *is* priority — the template posts index + 1 — so the reorder
    // controls are the priority editor and getting them wrong silently changes
    // which source ships an order first.
    it('reorders without dropping or duplicating a row', () => {
        const s = createStockSources({
            selectable: SELECTABLE,
            assigned: [
                { source_code: 'a', name: 'Depot A' },
                { source_code: 'b', name: 'Depot B' },
                { source_code: 'c', name: 'Warehouse C' },
            ],
        });

        s.moveDown(0);
        expect(s.assigned.map((x) => x.source_code)).toEqual(['b', 'a', 'c']);

        s.moveUp(2);
        expect(s.assigned.map((x) => x.source_code)).toEqual(['b', 'c', 'a']);
    });

    it('does nothing when asked to move past either end', () => {
        const s = createStockSources({
            assigned: [
                { source_code: 'a', name: 'Depot A' },
                { source_code: 'b', name: 'Depot B' },
            ],
        });

        s.moveUp(0);
        s.moveDown(1);

        expect(s.assigned.map((x) => x.source_code)).toEqual(['a', 'b']);
    });

    it('unassigns by index and puts the source back in the picker', () => {
        const s = createStockSources({
            selectable: SELECTABLE,
            assigned: [
                { source_code: 'a', name: 'Depot A' },
                { source_code: 'b', name: 'Depot B' },
            ],
        });

        s.unassign(0);

        expect(s.assigned.map((x) => x.source_code)).toEqual(['b']);
        expect(s.available.map((x) => x.code)).toEqual(['a', 'c']);
    });
});
