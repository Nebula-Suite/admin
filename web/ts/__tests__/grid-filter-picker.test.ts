import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { registerGridFilterPicker } from '../components/grid-filter-picker';

/**
 * The picker registers itself against Alpine, so the tests grab the factory the
 * way Alpine would and drive the returned object directly. That keeps them
 * about the search behaviour rather than about Alpine.
 */
type PickerFactory = (config?: Record<string, unknown>) => Record<string, unknown>;

function factory(): PickerFactory {
    let captured: PickerFactory | null = null;
    (window as unknown as { Alpine: unknown }).Alpine = {
        data: (_name: string, fn: PickerFactory) => {
            captured = fn;
        },
    };
    registerGridFilterPicker();
    if (!captured) throw new Error('component did not register');
    return captured;
}

function picker(config: Record<string, unknown> = {}): any {
    return factory()({ searchUrl: '/nebula/selection/search', source: 'catalog_category', ...config });
}

function jsonOnce(items: unknown[], hasMore = false): Response {
    return {
        ok: true,
        json: () => Promise.resolve({ items, hasMore }),
    } as unknown as Response;
}

describe('nebulaGridFilterPicker', () => {
    beforeEach(() => {
        (window as unknown as { NebulaI18n?: Record<string, string> }).NebulaI18n = {};
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('asks the endpoint for the source, the term and the page', async () => {
        const fetchMock = vi.fn().mockResolvedValue(jsonOnce([{ id: 4, label: 'Gear / Bags' }]));
        vi.stubGlobal('fetch', fetchMock);

        const p = picker();
        p.term = 'bags';
        await p.run(true);

        const [requestUrl] = fetchMock.mock.calls[0] ?? [];
        const url = new URL(String(requestUrl), 'http://localhost');
        expect(url.searchParams.get('source')).toBe('catalog_category');
        expect(url.searchParams.get('q')).toBe('bags');
        expect(url.searchParams.get('page')).toBe('1');
        expect(p.rows).toEqual([{ id: 4, label: 'Gear / Bags' }]);
    });

    // The whole point of the filter type: the page carries no options, so the
    // first list has to be fetched. Doing it on init would put one request per
    // pickable column on every grid render, for a control nobody has opened.
    it('browses once when the popover first opens, and not again', async () => {
        const fetchMock = vi.fn().mockResolvedValue(jsonOnce([]));
        vi.stubGlobal('fetch', fetchMock);

        const p = picker();
        p.ensureLoaded();
        await Promise.resolve();
        await Promise.resolve();
        p.ensureLoaded();

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    // A slow first request must not land on top of a later, narrower one. The
    // visible failure is a list that does not match what was typed.
    it('drops a stale response that arrives after a newer one', async () => {
        let releaseFirst: (r: Response) => void = () => undefined;
        const first = new Promise<Response>((resolve) => {
            releaseFirst = resolve;
        });
        const fetchMock = vi
            .fn()
            .mockReturnValueOnce(first)
            .mockResolvedValueOnce(jsonOnce([{ id: 4, label: 'Gear / Bags' }]));
        vi.stubGlobal('fetch', fetchMock);

        const p = picker();
        const slow = p.run(true);
        await p.run(true);
        releaseFirst(jsonOnce([{ id: 1, label: 'Stale' }]));
        await slow;

        expect(p.rows).toEqual([{ id: 4, label: 'Gear / Bags' }]);
    });

    it('appends the next page rather than replacing', async () => {
        const fetchMock = vi
            .fn()
            .mockResolvedValueOnce(jsonOnce([{ id: 1, label: 'One' }], true))
            .mockResolvedValueOnce(jsonOnce([{ id: 2, label: 'Two' }], false));
        vi.stubGlobal('fetch', fetchMock);

        const p = picker();
        await p.run(true);
        expect(p.hasMore).toBe(true);

        p.loadMore();
        await Promise.resolve();
        await Promise.resolve();
        await Promise.resolve();

        expect(p.rows.map((r: { label: string }) => r.label)).toEqual(['One', 'Two']);
        expect(p.hasMore).toBe(false);
    });

    // A refused search (the source's ACL) or an unreachable one returns no
    // rows. Rendering that as an empty list says "no such category", which is a
    // different answer and a wrong one.
    it('says a failed search failed instead of showing an empty list', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 403 } as Response));

        const p = picker();
        await p.run(true);

        expect(p.error).toBe('Search is unavailable.');
        expect(p.rows).toEqual([]);
        expect(p.loading).toBe(false);
    });

    it('says so when the column names no source', async () => {
        const fetchMock = vi.fn();
        vi.stubGlobal('fetch', fetchMock);

        const p = picker({ source: '' });
        await p.run(true);

        expect(fetchMock).not.toHaveBeenCalled();
        expect(p.error).toBe('Search is unavailable.');
    });

    // Sources written for other purposes return `name`; the endpoint contract
    // is `label`. Both render, and a row with no id at all is dropped rather
    // than rendered as a button that filters on undefined.
    it('accepts label, name or title, and drops a row with no id', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue(
                jsonOnce([
                    { id: 1, label: 'By label' },
                    { id: 2, name: 'By name' },
                    { id: 3, title: 'By title' },
                    { label: 'No id' },
                    'not an object',
                ]),
            ),
        );

        const p = picker();
        await p.run(true);

        expect(p.rows).toEqual([
            { id: 1, label: 'By label' },
            { id: 2, label: 'By name' },
            { id: 3, label: 'By title' },
        ]);
    });
});
