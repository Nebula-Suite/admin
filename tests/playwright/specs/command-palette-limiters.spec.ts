import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Limiter keywords in the Cmd-K palette: a leading `prefix:` searches one record source and no
 * pages, and the empty palette lists the prefixes the role has.
 *
 * The prefixes are read from the page rather than restated here, so the spec follows di.xml. Which
 * role sees which source is `role-templates.spec.ts`'s question, not this one's.
 */

type Source = { alias: string; label: string; prefix: string };

async function sources(page: Page): Promise<Source[]> {
    return page.evaluate(() => {
        const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
        if (!el) return [];
        // @ts-expect-error Alpine is a page global
        return Alpine.$data(el).sources;
    });
}

async function openPalette(page: Page) {
    await page.keyboard.press('ControlOrMeta+k');
    const dialog = page.locator('dialog.nebula-palette');
    await expect(dialog).toBeVisible();
    return dialog;
}

test.describe('the Cmd-K palette limits a search to one source', () => {
    let prefixed: Source[];

    test.beforeEach(async ({ page }) => {
        await page.goto(adminUrl('admin/dashboard/'), { waitUntil: 'domcontentloaded' });
        prefixed = (await sources(page)).filter((s) => s.prefix);
        expect(prefixed.length, 'No record source carries a prefix.').toBeGreaterThan(1);
    });

    test('the empty palette lists every prefix the role has', async ({ page }) => {
        const dialog = await openPalette(page);
        const hint = dialog.locator('.nebula-palette__hint').first();

        await expect(hint).toBeVisible();
        await expect(hint.locator('kbd')).toHaveText(prefixed.map((s) => `${s.prefix}:`));
    });

    test('a prefix queries only its source and offers no pages', async ({ page }) => {
        const orders = prefixed.find((s) => s.alias === 'sales_order');
        test.skip(!orders, 'Orders carry no prefix for this role.');

        const queried: string[] = [];
        page.on('request', (request) => {
            const url = new URL(request.url());
            if (url.pathname.includes('/selection/search')) {
                queried.push(url.searchParams.get('source') ?? '');
            }
        });

        const dialog = await openPalette(page);
        const input = dialog.getByRole('combobox', { name: 'Search commands' });
        await input.fill(`${orders!.prefix}: 000`);

        await expect(dialog.locator('.nebula-palette__hint:visible', { hasText: orders!.label })).toBeVisible();
        await expect.poll(() => queried.length).toBeGreaterThan(0);
        expect([...new Set(queried)]).toEqual(['sales_order']);

        // "dashboard" would match the Dashboard page unprefixed; behind a prefix it must not.
        await input.fill(`${orders!.prefix}: dashboard`);
        await expect(dialog.locator('.nebula-picker-row__meta', { hasText: /^(?!Orders\b)/ })).toHaveCount(0);
    });

    test('a prefix with too short a term asks for more rather than saying nothing matches', async ({ page }) => {
        const dialog = await openPalette(page);
        await dialog.getByRole('combobox', { name: 'Search commands' }).fill(`${prefixed[0].prefix}:`);

        await expect(dialog.locator('.nebula-palette__hint', { hasText: 'at least' })).toBeVisible();
        await expect(dialog.getByText('Nothing matches that.')).toBeHidden();
    });

    test('an unknown prefix is searched as plain text', async ({ page }) => {
        const dialog = await openPalette(page);
        await dialog.getByRole('combobox', { name: 'Search commands' }).fill('zz: dashboard');

        await expect(dialog.locator('.nebula-palette__hint')).toHaveCount(2);
        await expect(dialog.locator('.nebula-palette__hint:visible')).toHaveCount(0);
    });

    test('the jump only looks in the source behind the prefix', async ({ page }) => {
        const products = prefixed.find((s) => s.alias === 'catalog_product');
        const orders = prefixed.find((s) => s.alias === 'sales_order');
        test.skip(!products || !orders, 'Products or orders carry no prefix for this role.');

        const sku = await page.evaluate(async () => {
            const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
            // @ts-expect-error Alpine is a page global
            const data = Alpine.$data(el);
            const sep = data.searchUrl.indexOf('?') === -1 ? '?' : '&';
            const response = await fetch(`${data.searchUrl}${sep}source=catalog_product&q=&limit=20`);
            const body = await response.json();
            return (body.items as { sku?: string; url?: string }[])
                .find((row) => row.url && row.sku && !/\s/.test(row.sku))?.sku ?? '';
        });
        test.skip(!sku, 'This install has no products.');

        const recordKeys = () => page.evaluate(() => {
            const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
            // @ts-expect-error Alpine is a page global
            const data = Alpine.$data(el);
            return data.loading ? null : (data.records as { key: string }[]).map((row) => row.key);
        });

        const dialog = await openPalette(page);
        const input = dialog.getByRole('combobox', { name: 'Search commands' });

        await input.fill(`${products!.prefix}:${sku}`);
        await expect.poll(async () => (await recordKeys())?.[0]).toBe(`r:catalog_product:${sku}`);

        await input.fill(`${orders!.prefix}:${sku}`);
        await expect.poll(async () => {
            const keys = await recordKeys();
            return keys === null ? null : keys.includes(`r:catalog_product:${sku}`);
        }).toBe(false);
    });
});
