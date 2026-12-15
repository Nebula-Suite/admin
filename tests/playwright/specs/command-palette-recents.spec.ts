import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Cmd-K pins and recents: with an empty query the palette lists this admin's pins first, then the
 * pages and records they opened last, and drops whatever the role can no longer reach.
 *
 * Every test starts from an empty history under the admin's own storage key and clears it again
 * afterwards, so the order of specs in a run does not matter and the admin's real history is not
 * left polluted by the suite.
 */

type PaletteState = { storageKey: string; searchUrl: string; sources: { alias: string }[] };
type Entry = { key?: string; source?: string; ref?: string | number; at: number };
type Stored = { pins: Entry[]; recents: Entry[] };

/** Every stored entry carries a key or a source and ref, and nothing a label or url could leak. */
function expectOnlyKeys(data: Stored) {
    for (const entry of [...data.pins, ...data.recents]) {
        expect(Object.keys(entry).sort()).toEqual(entry.source ? ['at', 'ref', 'source'] : ['at', 'key']);
    }
}

async function paletteState(page: Page): Promise<PaletteState> {
    return page.evaluate(() => {
        const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
        if (!el) return { storageKey: '', searchUrl: '', sources: [] };
        // @ts-expect-error Alpine is a page global
        const data = Alpine.$data(el);
        return { storageKey: data.storageKey, searchUrl: data.searchUrl, sources: data.sources };
    });
}

async function stored(page: Page, key: string): Promise<Stored> {
    return page.evaluate((k) => JSON.parse(localStorage.getItem(k) || '{"pins":[],"recents":[]}'), key);
}

async function writeStored(page: Page, key: string, value: unknown): Promise<void> {
    await page.evaluate(([k, v]) => localStorage.setItem(k, JSON.stringify(v)), [key, value] as const);
}

/** Opens the palette with the keyboard and returns its rows, waiting for the history to settle. */
async function openPalette(page: Page) {
    await page.keyboard.press('ControlOrMeta+k');
    const dialog = page.locator('dialog.nebula-palette');
    await expect(dialog).toBeVisible();
    await expect.poll(() => page.evaluate(() => {
        const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
        // @ts-expect-error Alpine is a page global
        return el ? Alpine.$data(el).historyReady : false;
    })).toBe(true);
    return dialog;
}

function titles(dialog: ReturnType<Page['locator']>) {
    return dialog.locator('.nebula-palette__item .nebula-picker-row__title');
}

test.describe('the Cmd-K palette remembers pins and recents', () => {
    let state: PaletteState;

    test.beforeEach(async ({ page }) => {
        await page.goto(adminUrl('admin/dashboard/'), { waitUntil: 'domcontentloaded' });
        state = await paletteState(page);
        expect(state.storageKey, 'The palette shipped no storage key.').toMatch(/^nebula\.palette\.\d+$/);
        await page.evaluate((k) => localStorage.removeItem(k), state.storageKey);
    });

    test.afterEach(async ({ page }) => {
        await page.evaluate((k) => localStorage.removeItem(k), state.storageKey).catch(() => undefined);
    });

    test('an empty query lists the pages visited last, newest first', async ({ page }) => {
        await page.goto(adminUrl('sales/order/'), { waitUntil: 'domcontentloaded' });
        await page.goto(adminUrl('customer/index/'), { waitUntil: 'domcontentloaded' });

        const dialog = await openPalette(page);
        const rows = titles(dialog);

        await expect(rows.nth(0)).toHaveText('All Customers');
        await expect(rows.nth(1)).toHaveText('Orders');
        expectOnlyKeys(await stored(page, state.storageKey));
    });

    test('a pinned entry comes first and survives a reload', async ({ page }) => {
        await page.goto(adminUrl('sales/order/'), { waitUntil: 'domcontentloaded' });
        await page.goto(adminUrl('customer/index/'), { waitUntil: 'domcontentloaded' });

        let dialog = await openPalette(page);
        await expect(titles(dialog).nth(1)).toHaveText('Orders');
        await page.keyboard.press('ArrowDown');
        await page.keyboard.press('Alt+KeyP');

        await expect(titles(dialog).nth(0)).toHaveText('Orders');
        await expect(dialog.locator('.nebula-palette__pin').nth(0)).toHaveAttribute('aria-pressed', 'true');
        expectOnlyKeys(await stored(page, state.storageKey));

        await page.reload({ waitUntil: 'domcontentloaded' });
        dialog = await openPalette(page);
        await expect(titles(dialog).nth(0)).toHaveText('Orders');
        await expect(dialog.locator('.nebula-palette__pin').nth(0)).toHaveAttribute('aria-pressed', 'true');

        // Unpinning hands it back to its place among the recents.
        await dialog.locator('.nebula-palette__pin').nth(0).click();
        await expect(dialog.locator('.nebula-palette__pin[aria-pressed="true"]')).toHaveCount(0);
        expect((await stored(page, state.storageKey)).pins).toEqual([]);
    });

    test('a recent record is offered with its live label and reopens through a live url', async ({ page }) => {
        // The first record any offered source returns, so the spec needs no fixture and runs on
        // whatever record sources this install and role have.
        const found = await page.evaluate(async ({ url, aliases }) => {
            const sep = url.indexOf('?') === -1 ? '?' : '&';
            for (const alias of aliases) {
                const response = await fetch(`${url}${sep}source=${alias}&q=&limit=5`);
                if (!response.ok) continue;
                const body = await response.json();
                const row = ((body.items || []) as { id: number; ref?: string; url?: string }[]).find((r) => r.url);
                if (row) return { alias, id: row.ref ?? row.id, url: row.url! };
            }
            return null;
        }, { url: state.searchUrl, aliases: state.sources.map((s) => s.alias) });
        test.skip(!found, 'No record source offered to this admin returns a row.');

        const key = `r:${found!.alias}:${found!.id}`;
        const path = new URL(found!.url).pathname.replace(/\/key\/[^/]+\/?$/, '');
        // Stored as an earlier version left it, label and path included. Read must strip them.
        await writeStored(page, state.storageKey, {
            pins: [],
            recents: [{ key, label: 'Label from last week', path: 'Old', source: found!.alias, id: found!.id }],
        });

        const dialog = await openPalette(page);
        const rewritten = await stored(page, state.storageKey);
        expectOnlyKeys(rewritten);
        expect(rewritten.recents).toEqual([{ source: found!.alias, ref: found!.id, at: 0 }]);

        const row = dialog.locator('.nebula-palette__item').first();
        await expect(row.locator('.nebula-picker-row__title')).not.toHaveText('Label from last week');
        await row.click();

        await expect(page).toHaveURL((url) => url.pathname.startsWith(path));
        const after = await stored(page, state.storageKey);
        expectOnlyKeys(after);
        expect(`r:${after.recents[0].source}:${after.recents[0].ref}`).toBe(key);
    });

    test('entries the role can no longer reach are dropped and forgotten', async ({ page }) => {
        const unreachable = [
            // A page that is not in this role's menu, as after losing its ACL resource.
            { key: 'p:/admin/nowhere/at-all', label: 'Gone page', path: 'Nowhere' },
            // A source this role is not offered.
            { key: 'r:not_a_source:1', label: 'Gone source', path: 'Nowhere', source: 'not_a_source', id: 1 },
        ];
        if (state.sources.some((s) => s.alias === 'catalog_product')) {
            // A record its source no longer returns.
            unreachable.push({
                key: 'r:catalog_product:2147483646',
                label: 'Gone record',
                path: 'Products',
                source: 'catalog_product',
                id: 2147483646,
            });
        }
        await writeStored(page, state.storageKey, { pins: [unreachable[0]], recents: unreachable });

        const dialog = await openPalette(page);
        for (const label of ['Gone page', 'Gone source', 'Gone record']) {
            await expect(titles(dialog).filter({ hasText: label })).toHaveCount(0);
        }

        const after = await stored(page, state.storageKey);
        expect(after.pins).toEqual([]);
        expect(after.recents).toEqual([]);
    });
});
