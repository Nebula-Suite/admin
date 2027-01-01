import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Store setup records as Cmd-K palette rows: admin users, product attributes, customer groups,
 * URL rewrites and store views. Typing a row's title offers it under its group, the row opens its
 * edit page, and the id it carries is the value its source resolves a pin or recent by.
 *
 * Test records are read from the palette's own search endpoint, so the spec carries no fixture.
 * A stock install has at least one of each (the admin running the suite, a visible attribute, the
 * stock groups, a store view and, once a product is saved, a rewrite); a source with nothing to
 * offer is skipped rather than failed.
 */

type PaletteState = { searchUrl: string; resolveUrl: string; perSource: number; sources: { alias: string }[] };
type Row = { id: number; ref?: string | number; label?: string; url?: string };

const SOURCES = [
    { alias: 'admin_user', group: 'Admin Users', edit: (id: number) => `/user/edit/user_id/${id}/` },
    { alias: 'catalog_product_attribute', group: 'Product Attributes', edit: (id: number) => `/product_attribute/edit/attribute_id/${id}/` },
    { alias: 'customer_group', group: 'Customer Groups', edit: (id: number) => `/customer/group/edit/id/${id}/` },
    { alias: 'url_rewrite', group: 'URL Rewrites', edit: (id: number) => `/url_rewrite/edit/id/${id}/` },
    { alias: 'store', group: 'Store Views', edit: (id: number) => `/system_store/editStore/store_id/${id}/` },
];

async function paletteState(page: Page): Promise<PaletteState> {
    return page.evaluate(() => {
        const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
        if (!el) return { searchUrl: '', resolveUrl: '', perSource: 0, sources: [] };
        // @ts-expect-error Alpine is a page global
        const data = Alpine.$data(el);
        return { searchUrl: data.searchUrl, resolveUrl: data.resolveUrl, perSource: data.perSource, sources: data.sources };
    });
}

async function rows(page: Page, url: string, params: string): Promise<Row[]> {
    return page.evaluate(async ([base, query]) => {
        const sep = base.indexOf('?') === -1 ? '?' : '&';
        const response = await fetch(`${base}${sep}${query}`);
        if (!response.ok) return [];
        return ((await response.json()).items || []) as Row[];
    }, [url, params] as const);
}

/**
 * A row of `alias` that the palette would show when its own title is typed: a search for the
 * title returns it within the palette's per-source quota.
 */
async function findableRow(page: Page, state: PaletteState, alias: string): Promise<Row | undefined> {
    for (const row of await rows(page, state.searchUrl, `source=${alias}&q=&limit=20`)) {
        if (!row.url || !row.label || row.label.length < 3) continue;
        const hits = await rows(
            page,
            state.searchUrl,
            `source=${alias}&q=${encodeURIComponent(row.label)}&limit=${state.perSource}`,
        );
        if (hits.some((hit) => hit.id === row.id)) return row;
    }
    return undefined;
}

/**
 * Answers the palette's jump and every search but `alias` with no rows, so a typed title costs the
 * shop one search instead of one per source. These sources have no prefix to limit it by.
 *
 * @param page the page whose requests are answered
 * @param alias the source whose search still reaches the shop
 */
async function searchOnly(page: Page, alias: string): Promise<void> {
    await page.route(
        (url) => /\/selection\/(search|jump)\b/.test(url.pathname) && url.searchParams.get('source') !== alias,
        (route) => route.fulfill({ json: { items: [] } }),
    );
}

test.describe('the Cmd-K palette finds store setup records', () => {
    let state: PaletteState;

    test.beforeEach(async ({ page }) => {
        await page.goto(adminUrl('admin/dashboard/'), { waitUntil: 'domcontentloaded' });
        state = await paletteState(page);
        expect(state.searchUrl, 'The palette shipped no search URL.').not.toBe('');
    });

    test('every store setup source is offered to an admin who holds all of them', () => {
        const aliases = state.sources.map((s) => s.alias);
        for (const { alias } of SOURCES) expect(aliases).toContain(alias);
    });

    for (const source of SOURCES) {
        test(`${source.group}: the title finds the row and the row opens its edit page`, async ({ page }) => {
            const record = await findableRow(page, state, source.alias);
            test.skip(!record, `No ${source.group.toLowerCase()} row here to search for.`);

            await searchOnly(page, source.alias);
            await page.keyboard.press('ControlOrMeta+k');
            const dialog = page.locator('dialog.nebula-palette');
            await expect(dialog).toBeVisible();
            await dialog.getByRole('combobox', { name: 'Search commands' }).fill(record!.label!);

            const row = dialog.locator('.nebula-palette__item')
                .filter({ has: page.locator('.nebula-picker-row__meta', { hasText: new RegExp(`^${source.group}\\b`) }) })
                .filter({ has: page.locator('.nebula-picker-row__title', { hasText: record!.label! }) })
                .first();
            await expect(row).toBeVisible();
            await row.click();

            await expect(page).toHaveURL((url) => url.pathname.includes(source.edit(record!.id)));
        });

        test(`${source.group}: the stored ref resolves back to the same row`, async ({ page }) => {
            const [record] = (await rows(page, state.searchUrl, `source=${source.alias}&q=&limit=1`));
            test.skip(!record, `No ${source.group.toLowerCase()} row here to resolve.`);

            const ref = record.ref ?? record.id;
            const resolved = await rows(page, state.resolveUrl, `source=${source.alias}&values=${encodeURIComponent(String(ref))}`);
            expect(resolved.map((r) => r.ref ?? r.id)).toEqual([ref]);
            expect(resolved[0].label).toBe(record.label);
        });
    }
});
