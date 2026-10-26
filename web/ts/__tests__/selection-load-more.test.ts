import { beforeEach, describe, expect, it, vi } from 'vitest';
import { registerSelection } from '../components/selection';

/**
 * Load more against the search endpoint as it behaves: it asks its source for one row beyond the limit to learn
 * whether more exist, and Magento's collection answers a page past the end with its last page.
 */

type SelectionComponent = Record<string, any>;

let factory: (config?: Record<string, unknown>) => SelectionComponent;

const CATALOG = Array.from({ length: 16 }, (_, i) => ({ id: String(i + 1) }));

/**
 * @param {string} url
 * @returns {{ items: { id: string }[], hasMore: boolean }} what nebula/selection/search answers
 */
function endpoint(url: string): { items: { id: string }[]; hasMore: boolean } {
    const params = new URL(url, 'https://shop.test').searchParams;
    const limit = Number(params.get('limit'));
    const exclude = (params.get('exclude') ?? '').split(',').filter(Boolean);
    const pageSize = limit + 1;
    const rows = CATALOG.filter((r) => !exclude.includes(r.id));
    const lastPage = Math.max(1, Math.ceil(rows.length / pageSize));
    const page = Math.min(Number(params.get('page')), lastPage);
    const found = rows.slice((page - 1) * pageSize, page * pageSize);

    return { items: found.slice(0, limit), hasMore: found.length > limit };
}

beforeEach(() => {
    (window as any).Alpine = {
        data: (_name: string, fn: (config?: Record<string, unknown>) => SelectionComponent) => {
            factory = fn;
        },
    };
    vi.stubGlobal('fetch', vi.fn(async (url: string) => ({ json: async () => endpoint(url) })));
    registerSelection();
});

const settle = (): Promise<void> => new Promise((resolve) => setTimeout(resolve, 0));

describe('load more', () => {
    it('reaches every row once, including the one the first page held back', async () => {
        const c = factory({ valueKey: 'id', maxResults: 15, searchUrl: '/search' });
        c.search();
        await settle();
        expect(c.searchResults).toHaveLength(15);
        expect(c.hasMore).toBe(true);

        c.loadMore();
        await settle();

        expect(c.searchResults.map((r: { id: string }) => r.id)).toEqual(CATALOG.map((r) => r.id));
        expect(c.hasMore).toBe(false);
    });
});
