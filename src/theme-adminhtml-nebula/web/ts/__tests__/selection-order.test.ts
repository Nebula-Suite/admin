import { beforeEach, describe, expect, it } from 'vitest';
import { registerSelection } from '../components/selection';

/**
 * Reordering a picker's selected rows. A `links` picker posts each row's index as its position, so the row order is
 * the order core saves for related products and grouped children.
 */

type SelectionComponent = Record<string, any>;

let factory: (config?: Record<string, unknown>) => SelectionComponent;

beforeEach(() => {
    (window as any).Alpine = {
        data: (_name: string, fn: (config?: Record<string, unknown>) => SelectionComponent) => {
            factory = fn;
        },
    };
    registerSelection();
});

/** @returns a picker holding rows a, b and c, in that order */
function picker(): SelectionComponent {
    return factory({ valueKey: 'id', items: [{ id: 'a' }, { id: 'b' }, { id: 'c' }] });
}

const ids = (c: SelectionComponent): string[] => c.items.map((row: { id: string }) => row.id);

describe('moving a selected row', () => {
    it('moves a row up one place', () => {
        const c = picker();
        c.moveItem(2, -1);
        expect(ids(c)).toEqual(['a', 'c', 'b']);
    });

    it('moves a row down one place', () => {
        const c = picker();
        c.moveItem(0, 1);
        expect(ids(c)).toEqual(['b', 'a', 'c']);
    });

    it('leaves the list alone at either end', () => {
        const c = picker();
        c.moveItem(0, -1);
        c.moveItem(2, 1);
        expect(ids(c)).toEqual(['a', 'b', 'c']);
    });
});
