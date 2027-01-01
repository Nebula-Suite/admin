import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Products and categories as Cmd-K palette rows: typing a SKU, a product name or a category name
 * offers a row that opens the edit page.
 *
 * The test record is read from the same search endpoint the palette uses, through the keyed URL
 * the page rendered, so the spec carries no catalog fixture and runs on any install with at least
 * one product and one category below the root. What role may see these rows is
 * `role-templates.spec.ts`'s question, not this one's.
 */

type PaletteState = { searchUrl: string; sources: { alias: string }[] };
type Row = { id: number; name?: string; label?: string; sku?: string; url?: string };

async function paletteState(page: Page): Promise<PaletteState> {
    return page.evaluate(() => {
        const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
        if (!el) return { searchUrl: '', sources: [] };
        // @ts-expect-error Alpine is a page global
        const data = Alpine.$data(el);
        return { searchUrl: data.searchUrl, sources: data.sources };
    });
}

async function firstRow(page: Page, searchUrl: string, alias: string, q: string): Promise<Row | undefined> {
    return page.evaluate(async ([url, source, query]) => {
        const sep = url.indexOf('?') === -1 ? '?' : '&';
        const response = await fetch(`${url}${sep}source=${source}&q=${encodeURIComponent(query)}&limit=20`);
        const body = await response.json();
        return (body.items as Row[]).find((row) => row.url);
    }, [searchUrl, alias, q] as const);
}

/**
 * Opens the palette with the keyboard, types the query and returns the row filed under `group`
 * whose title is `title`.
 */
async function search(page: Page, query: string, group: string, title: string) {
    await page.keyboard.press('ControlOrMeta+k');
    const dialog = page.locator('dialog.nebula-palette');
    await expect(dialog).toBeVisible();
    await dialog.getByRole('combobox', { name: 'Search commands' }).fill(query);

    return dialog.locator('.nebula-palette__item')
        .filter({ has: page.locator('.nebula-picker-row__meta', { hasText: new RegExp(`^${group}\\b`) }) })
        .filter({ has: page.locator('.nebula-picker-row__title', { hasText: title }) })
        .first();
}

test.describe('the Cmd-K palette finds catalog records', () => {
    let state: PaletteState;

    test.beforeEach(async ({ page }) => {
        await page.goto(adminUrl('admin/dashboard/'), { waitUntil: 'domcontentloaded' });
        state = await paletteState(page);
        expect(state.searchUrl, 'The palette shipped no search URL.').not.toBe('');
    });

    test('products and categories are offered to an admin who holds both', () => {
        const aliases = state.sources.map((s) => s.alias);
        expect(aliases).toContain('catalog_product');
        expect(aliases).toContain('catalog_category');
    });

    test('a SKU finds the product and the row opens its edit page', async ({ page }) => {
        const product = await firstRow(page, state.searchUrl, 'catalog_product', '');
        test.skip(!product, 'This install has no products.');

        const row = await search(page, product!.sku!, 'Products', product!.name!);
        await expect(row).toBeVisible();
        await row.click();

        await expect(page).toHaveURL(new RegExp(`/catalog/product/edit/id/${product!.id}/`));
    });

    test('a product name finds the product', async ({ page }) => {
        const product = await firstRow(page, state.searchUrl, 'catalog_product', '');
        test.skip(!product, 'This install has no products.');

        const row = await search(page, product!.name!, 'Products', product!.name!);
        await expect(row).toBeVisible();
        await expect(row.locator('.nebula-picker-row__meta')).toHaveText(`Products › ${product!.sku}`);
    });

    test('a category name finds the category and the row opens its edit page', async ({ page }) => {
        // A leaf below the root, so the name is not one every path in the tree starts with.
        const category = await firstRow(page, state.searchUrl, 'catalog_category', '/');
        test.skip(!category, 'This install has no category below the root.');

        const row = await search(page, category!.name!, 'Categories', category!.label!);
        await expect(row).toBeVisible();
        await row.click();

        await expect(page).toHaveURL(new RegExp(`/catalog/category/edit/id/${category!.id}/`));
    });
});
