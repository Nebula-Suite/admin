import { beforeEach, describe, expect, it, vi } from 'vitest';
import { registerSelection } from '../components/selection';

/**
 * The line a picker shows above its results when the endpoint sends one.
 *
 * It exists for the category merchandiser, whose untyped picker is seeded from
 * the category's neighbourhood rather than from the whole catalogue: a short
 * list with nothing explaining it reads as a small catalogue. The four pickers
 * whose endpoints send no `notice` have to be unchanged by it, which is most of
 * what is asserted here.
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

/** `fetchPage` starts a promise chain rather than returning one, so a test that
 *  wants the answer has to wait for the microtasks it queued. */
const settled = (): Promise<void> => new Promise((resolve) => setTimeout(resolve, 0));

/** A picker whose next fetch answers with `payload`. */
function picker(payload: Record<string, unknown>) {
    (globalThis as any).fetch = vi.fn().mockResolvedValue({ json: async () => payload });

    return factory({ valueKey: 'id', searchUrl: '/search' });
}

describe('the endpoint explains its result set', () => {
    it('starts with nothing to say', () => {
        expect(picker({}).notice).toBe('');
    });

    it('shows what a seeded response says about itself', async () => {
        const c = picker({ items: [{ id: 1 }], notice: 'Showing 46 products from this category.' });

        c.fetchPage(false);
        await settled();

        expect(c.notice).toBe('Showing 46 products from this category.');
    });

    /** Typing leaves the seed behind, so the line describing it has to go too. */
    it('clears the line when the next response does not send one', async () => {
        const c = picker({ items: [], notice: 'seeded' });
        c.fetchPage(false);
        await settled();

        (globalThis as any).fetch = vi.fn().mockResolvedValue({ json: async () => ({ items: [] }) });
        c.fetchPage(false);
        await settled();

        expect(c.notice).toBe('');
    });

    /** Load more extends the set the line already describes; rewriting it would only flicker. */
    it('leaves the line alone when a page is appended', async () => {
        const c = picker({ items: [], notice: 'seeded' });
        c.fetchPage(false);
        await settled();

        (globalThis as any).fetch = vi.fn().mockResolvedValue({ json: async () => ({ items: [] }) });
        c.fetchPage(true);
        await settled();

        expect(c.notice).toBe('seeded');
    });

    it('is empty for the pickers whose endpoints send no notice', async () => {
        const c = picker({ items: [{ id: 1 }, { id: 2 }], hasMore: true });

        c.fetchPage(false);
        await settled();

        expect(c.notice).toBe('');
        expect(c.searchResults).toHaveLength(2);
        expect(c.hasMore).toBe(true);
    });

    it('is dropped when the picker is reopened, before the first response lands', () => {
        const c = picker({ items: [] });
        c.notice = 'stale';

        c.openPicker();

        expect(c.notice).toBe('');
    });
});
