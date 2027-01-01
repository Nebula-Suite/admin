import { test, expect, type Page } from '@playwright/test';
import { adminUrl, env } from '../support/env';

/**
 * The Cmd-K jump: a pasted admin URL or an exact SKU goes straight to the record, ahead of every
 * other record and behind every page row, and Enter opens it with this session's own key.
 *
 * The pasted URLs carry a made up key, as one copied from another session would, so a palette that
 * followed the pasted string would land on the Dashboard instead of the product. The test product
 * is read from the search endpoint, so the spec needs no catalog fixture. Which role may see a hit
 * is covered by `JumpResolverTest`, since the CI shop has one admin.
 */

type PaletteState = { searchUrl: string; storageKey: string; jumpUrl: string };
type Row = { id: number; name: string; sku: string; url?: string };

async function paletteState(page: Page): Promise<PaletteState> {
    return page.evaluate(() => {
        const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
        if (!el) return { searchUrl: '', storageKey: '', jumpUrl: '' };
        // @ts-expect-error Alpine is a page global
        const data = Alpine.$data(el);
        return { searchUrl: data.searchUrl, storageKey: data.storageKey, jumpUrl: data.jumpUrl };
    });
}

async function firstProduct(page: Page, searchUrl: string): Promise<Row | undefined> {
    return page.evaluate(async (url) => {
        const sep = url.indexOf('?') === -1 ? '?' : '&';
        const response = await fetch(`${url}${sep}source=catalog_product&q=&limit=20`);
        const body = await response.json();
        // A SKU with a space is not tried as a number, by design.
        return (body.items as Row[]).find((row) => row.url && row.sku && !/\s/.test(row.sku));
    }, searchUrl);
}

/** Types into the palette and waits for the record wave to land. */
async function type(page: Page, query: string) {
    await page.keyboard.press('ControlOrMeta+k');
    const dialog = page.locator('dialog.nebula-palette');
    await expect(dialog).toBeVisible();
    await dialog.getByRole('combobox', { name: 'Search commands' }).fill(query);
    await expect.poll(() => page.evaluate(() => {
        const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
        // @ts-expect-error Alpine is a page global
        const data = el ? Alpine.$data(el) : null;
        return data ? !data.loading && data.records.length > 0 : false;
    })).toBe(true);
    return dialog;
}

/** The palette's page count and the key of the first record, which follows the pages. */
async function firstRecord(page: Page): Promise<{ pages: number; key: string }> {
    return page.evaluate(() => {
        const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
        // @ts-expect-error Alpine is a page global
        const data = Alpine.$data(el);
        return { pages: data.pages.length, key: data.results[data.pages.length]?.key ?? '' };
    });
}

test.describe('the Cmd-K palette jumps to a pasted URL or an exact number', () => {
    let state: PaletteState;
    let product: Row | undefined;

    test.beforeEach(async ({ page }) => {
        await page.goto(adminUrl('admin/dashboard/'), { waitUntil: 'domcontentloaded' });
        state = await paletteState(page);
        expect(state.jumpUrl, 'The palette shipped no jump URL.').not.toBe('');
        await page.evaluate((k) => localStorage.removeItem(k), state.storageKey);
        product = await firstProduct(page, state.searchUrl);
    });

    test.afterEach(async ({ page }) => {
        await page.evaluate((k) => localStorage.removeItem(k), state.storageKey).catch(() => undefined);
    });

    test('a pasted product URL with a foreign key opens the product, remembered by reference', async ({ page }) => {
        test.skip(!product, 'This install has no products.');

        await type(page, `${env.adminUrl}/catalog/product/edit/id/${product!.id}/key/0123456789abcdef/`);
        const first = await firstRecord(page);
        expect(first.pages).toBe(0);
        expect(first.key).toBe(`r:catalog_product:${product!.sku}`);

        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(new RegExp(`/catalog/product/edit/id/${product!.id}/`));
        expect(page.url()).not.toContain('0123456789abcdef');

        const stored = await page.evaluate((k) => JSON.parse(localStorage.getItem(k) || '{}'), state.storageKey);
        expect(stored.recents[0].source).toBe('catalog_product');
        expect(stored.recents[0].ref).toBe(product!.sku);
        expect(Object.keys(stored.recents[0]).sort()).toEqual(['at', 'ref', 'source']);
    });

    test('an exact SKU leads the records', async ({ page }) => {
        test.skip(!product, 'This install has no products.');

        await type(page, product!.sku);
        expect((await firstRecord(page)).key).toBe(`r:catalog_product:${product!.sku}`);
    });

    test('a pasted URL of a menu page matches that page without its key', async ({ page }) => {
        const dialog = page.locator('dialog.nebula-palette');
        await page.keyboard.press('ControlOrMeta+k');
        await expect(dialog).toBeVisible();
        await dialog.getByRole('combobox', { name: 'Search commands' })
            .fill(`${env.adminUrl}/customer/index/index/key/0123456789abcdef/`);

        await expect(dialog.locator('.nebula-palette__item .nebula-picker-row__title').first())
            .toHaveText('All Customers');
    });
});
