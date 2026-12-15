import { beforeEach, describe, expect, it, vi } from 'vitest';
import { registerSelection } from '../components/selection';

/**
 * The shared picker's search-only mode, and — more importantly — proof that
 * turning it on changed nothing for the four callers that do not.
 *
 * `registerSelection` hands its factory to `Alpine.data`, so the test captures
 * that factory rather than importing a constructor: the component is only ever
 * built by Alpine in production, and building it the same way here means the
 * test cannot drift from how it is really made.
 */

type SelectionComponent = Record<string, any>;

let factory: (config?: Record<string, unknown>) => SelectionComponent;

beforeEach(() => {
    vi.restoreAllMocks();
    (window as any).Alpine = {
        data: (_name: string, fn: (config?: Record<string, unknown>) => SelectionComponent) => {
            factory = fn;
        },
    };
    registerSelection();
});

/** A component with `$dispatch` stubbed the way Alpine provides it. */
function picker(config: Record<string, unknown> = {}) {
    const dispatched: { name: string; detail: any }[] = [];
    const c = factory({ valueKey: 'id', ...config });
    c.$dispatch = (name: string, detail: unknown) => dispatched.push({ name, detail });

    return { c, dispatched };
}

describe('search-only mode', () => {
    it('hands the row to the host instead of keeping it', () => {
        const { c, dispatched } = picker({ emitOnly: true });
        c.searchResults = [{ id: 1, name: 'One' }, { id: 2, name: 'Two' }];

        c.addItem({ id: 1, name: 'One' });

        expect(dispatched).toHaveLength(1);
        expect(dispatched[0]!.name).toBe('nebula-selection:pick');
        expect(dispatched[0]!.detail.row.id).toBe(1);
        // The picker owns no selection in this mode.
        expect(c.items).toEqual([]);
    });

    it('takes a picked row off the results so it cannot be added twice', () => {
        const { c } = picker({ emitOnly: true });
        c.searchResults = [{ id: 1 }, { id: 2 }];

        c.addItem({ id: 1 });

        expect(c.searchResults.map((r: any) => r.id)).toEqual([2]);
    });

    /**
     * `single` and `withQty` are about a selection this mode does not have, so
     * they must not fire and leave the picker holding rows.
     */
    it('ignores single-select and qty, which belong to a selection it does not own', () => {
        const { c, dispatched } = picker({ emitOnly: true, single: true, withQty: true });
        c.searchOpen = true;

        c.addItem({ id: 7 });

        expect(c.items).toEqual([]);
        expect(c.searchOpen).toBe(true);
        expect(dispatched[0]!.detail.row.qty).toBeUndefined();
    });
});

describe('the four existing callers are untouched', () => {
    it('a normal picker still stages the row and dispatches nothing', () => {
        const { c, dispatched } = picker();
        c.searchResults = [{ id: 1 }, { id: 2 }];

        c.addItem({ id: 1 });

        expect(c.items.map((r: any) => r.id)).toEqual([1]);
        expect(c.searchResults.map((r: any) => r.id)).toEqual([2]);
        expect(dispatched).toHaveLength(0);
    });

    it('single-select still replaces the selection and closes', () => {
        const { c } = picker({ single: true });
        c.searchOpen = true;

        c.addItem({ id: 1 });
        c.addItem({ id: 2 });

        expect(c.items.map((r: any) => r.id)).toEqual([2]);
        expect(c.searchOpen).toBe(false);
    });

    it('withQty still defaults a fresh row to 1', () => {
        const { c } = picker({ withQty: true });

        c.addItem({ id: 1 });

        expect(c.items[0].qty).toBe(1);
    });

    it('emitOnly is off unless asked for', () => {
        expect(picker().c.emitOnly).toBe(false);
    });
});

describe('browse mode', () => {
    it('ignores a picked row and dispatches nothing', () => {
        const { c, dispatched } = picker({ emitOnly: true, browseOnly: true });
        c.searchResults = [{ id: 1 }, { id: 2 }];

        c.addItem({ id: 1 });

        expect(dispatched).toEqual([]);
        expect(c.searchResults.map((r: any) => r.id)).toEqual([1, 2]);
    });

    it('is off by default', () => {
        expect(picker().c.browseOnly).toBe(false);
    });
});
