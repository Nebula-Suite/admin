import { test, expect, type Page } from '@playwright/test';
import { readFileSync, readdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { adminUrl } from '../support/env';

const skinDirectory = resolve(__dirname, '../../../src/module-nebula-skin/view/adminhtml/nebula/skin');
const skins = readdirSync(skinDirectory).filter(file => file.endsWith('.json'))
    .map(file => JSON.parse(readFileSync(resolve(skinDirectory, file), 'utf8')));

async function applySkin(page: Page, skin: any, dark: boolean) {
    // Exercise every shipped palette on real rendered grids without changing
    // the installation's saved skin or the administrator's preferences.
    const light = Object.assign({}, ...['colors', 'density', 'shadows', 'transitions', 'accessibility', 'custom']
        .map(section => skin[section] ?? {}));
    const declarations = (variables: Record<string, string>) => Object.entries(variables)
        .map(([key, value]) => `${key}:${value}`).join(';');
    await page.evaluate(({ css, dark }) => {
        let style = document.getElementById('grid-skin-test');
        if (!style) {
            style = document.createElement('style');
            style.id = 'grid-skin-test';
            document.head.append(style);
        }
        style.textContent = css;
        document.documentElement.classList.toggle('dark', dark);
        document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
    }, { css: `:root{${declarations(light)}}.dark{${declarations(skin.dark)}}`, dark });
}

function rgb(hex: string): string {
    return `rgb(${[1, 3, 5].map(index => parseInt(hex.slice(index, index + 2), 16)).join(', ')})`;
}

test('dashboard tables share immediate stripes and hover colours in every skin and mode', async ({ page }) => {
    await page.setViewportSize({ width: 1600, height: 1000 });
    await page.goto(adminUrl('admin/dashboard/'));
    const tables = page.locator('.nebula-dashboard-table:visible');
    // Recent Orders, Bestsellers, Recent Searches and Trending on the seeded dashboard.
    await expect(tables).toHaveCount(4);
    for (const skin of skins) {
        for (const dark of [false, true]) {
            await test.step(`${skin.id}/${dark ? 'dark' : 'light'}`, async () => {
                await page.mouse.move(0, 0);
                await applySkin(page, skin, dark);
                const variables = { ...skin.custom, ...(dark ? skin.dark : {}) };
                const expected = [
                    rgb(variables['--nebula-grid-row-alt-bg']),
                    rgb(variables['--nebula-bg-primary']),
                    rgb(variables['--nebula-grid-row-alt-bg']),
                ];
                const colours = await tables.evaluateAll(elements => elements.map(table =>
                    Array.from(table.querySelectorAll('tbody > tr')).slice(0, 3).map(row => ({
                        row: getComputedStyle(row).backgroundColor,
                        cells: Array.from(row.children).map(cell => getComputedStyle(cell).backgroundColor),
                    }))));
                for (const rows of colours) {
                    expect(rows.map(row => row.row)).toEqual(expected);
                    expect(rows.every(row => row.cells.every(colour => colour === row.row))).toBe(true);
                }
                for (const table of await tables.all()) {
                    const row = table.locator('tbody > tr').first();
                    await row.hover();
                    await expect(row.locator('td').first()).toHaveCSS('background-color', rgb(variables['--nebula-bg-hover']));
                    await page.mouse.move(0, 0);
                    await expect(row.locator('td').first()).toHaveCSS('background-color', expected[0]);
                }
            });
        }
    }
});

test('dashboard tabs paint alternating rows as soon as their content loads', async ({ page }) => {
    await page.setViewportSize({ width: 1600, height: 1000 });
    for (const dark of [false, true]) {
        await page.goto(adminUrl('admin/dashboard/'));
        await applySkin(page, skins[0], dark);
        const tabs = page.locator('.nebula-dashboard-tabs');
        for (const [label, action] of [
            ['Most Viewed Products', 'productsViewed'],
            ['New Customers', 'customersNewest'],
            ['Customers', 'customersMost'],
        ]) {
            const response = page.waitForResponse(response => response.url().includes(`/dashboard/${action}/`)
                && response.request().method() === 'POST');
            await tabs.getByRole('button', { name: label, exact: true }).click();
            expect((await response).ok()).toBe(true);
            await expect(tabs.locator('.nebula-widget-loading')).toBeHidden();
            await expect(tabs.locator('.nebula-alert--error')).toHaveCount(0);
            const rows = tabs.locator('.nebula-dashboard-table:visible tbody > tr');
            await expect(rows.nth(2)).toBeVisible();
            const variables = { ...skins[0].custom, ...(dark ? skins[0].dark : {}) };
            const colours = await rows.evaluateAll(elements => elements.slice(0, 3).map(row => ({
                row: getComputedStyle(row).backgroundColor,
                cells: Array.from(row.children).map(cell => getComputedStyle(cell).backgroundColor),
            })));
            expect(colours.map(row => row.row)).toEqual([
                rgb(variables['--nebula-grid-row-alt-bg']),
                rgb(variables['--nebula-bg-primary']),
                rgb(variables['--nebula-grid-row-alt-bg']),
            ]);
            expect(colours.every(row => row.cells.every(colour => colour === row.row))).toBe(true);
        }
    }
});

for (const route of ['catalog/product/', 'catalog/product_attribute/']) {
    test(`stripes are painted before hover and restored after mouse-out: ${route}`, async ({ page }) => {
        await page.setViewportSize({ width: 1600, height: 1000 });
        await page.goto(adminUrl(route));
        const rows = page.locator('.nebula-grid__table tbody > .nebula-grid__row');
        await expect(rows.nth(2)).toBeVisible();
        for (const dark of [false, true]) {
            await page.evaluate(dark => {
                document.documentElement.classList.toggle('dark', dark);
                document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
            }, dark);
            const colours = await rows.evaluateAll(elements => elements.slice(0, 3).map(el => ({
                row: getComputedStyle(el).backgroundColor,
                cells: Array.from(el.children).map(cell => getComputedStyle(cell).backgroundColor),
            })));
            expect(colours[0].row).not.toBe(colours[1].row);
            expect(colours[0].row).toBe(colours[2].row);
            expect(colours.every(row => row.cells.every(colour => colour === row.row))).toBe(true);
            for (const index of [0, 1]) {
                await rows.nth(index).hover();
                await page.mouse.move(0, 0);
                await expect(rows.nth(index)).toHaveCSS('background-color', colours[index].row);
                await expect(rows.nth(index).locator('td').first()).toHaveCSS('background-color', colours[index].row);
            }
        }
    });
}

test('all skins alternate product rows and preserve hover in light and dark modes', async ({ page }) => {
    await page.setViewportSize({ width: 1600, height: 1000 });
    await page.goto(adminUrl('catalog/product/'));
    const rows = page.locator('.nebula-grid__table tbody > .nebula-grid__row');
    await expect(rows.nth(2)).toBeVisible();
    expect(skins.length).toBeGreaterThanOrEqual(19);
    for (const skin of skins) {
        for (const dark of [false, true]) {
            await test.step(`${skin.id}/${dark ? 'dark' : 'light'}`, async () => {
                await page.mouse.move(0, 0);
                await applySkin(page, skin, dark);
                const variables = { ...skin.custom, ...(dark ? skin.dark : {}) };
                const backgrounds = await rows.evaluateAll(elements => elements.slice(0, 3)
                    .map(el => getComputedStyle(el).backgroundColor));
                expect(backgrounds).toEqual([
                    rgb(variables['--nebula-grid-row-alt-bg']),
                    rgb(variables['--nebula-bg-primary']),
                    rgb(variables['--nebula-grid-row-alt-bg']),
                ]);
                expect(backgrounds[0]).not.toBe(backgrounds[1]);
                await rows.first().hover();
                await expect(rows.first()).toHaveCSS('background-color', rgb(variables['--nebula-bg-hover']));
            });
        }
    }
});

test('attribute flags use shared Yes/No badges in every skin and retain non-boolean labels', async ({ page }) => {
    await page.setViewportSize({ width: 1920, height: 1000 });
    await page.goto(adminUrl('catalog/product_attribute/'));
    const grid = page.locator('#nebula-grid-product_attributes_grid');
    const yes = grid.locator('tbody .nebula-boolean--yes').first();
    const no = grid.locator('tbody .nebula-boolean--no').first();
    await expect(yes).toBeVisible();
    await expect(no).toBeVisible();
    for (const key of ['is_required', 'is_user_defined', 'is_visible', 'is_searchable', 'is_comparable', 'is_used_for_promo_rules']) {
        const labels = await grid.locator(`tbody td[data-col="${key}"]`).allTextContents();
        expect(labels.length).toBeGreaterThan(0);
        expect(labels.every(label => /^(Yes|No)$/.test(label.trim()))).toBe(true);
    }
    const scopes = await grid.locator('tbody td[data-col="is_global"]').allTextContents();
    expect(scopes.every(label => ['Global', 'Website', 'Store View'].includes(label.trim()))).toBe(true);
    const filterable = await grid.locator('tbody td[data-col="is_filterable"]').allTextContents();
    expect(filterable.every(label => ['No', 'With results', 'Without results'].includes(label.trim()))).toBe(true);
    for (const skin of skins) {
        for (const dark of [false, true]) {
            await test.step(`${skin.id}/${dark ? 'dark' : 'light'}`, async () => {
                await applySkin(page, skin, dark);
                const variables = { ...skin.custom, ...(dark ? skin.dark : {}) };
                for (const [badge, state] of [[yes, 'yes'], [no, 'no']] as const) {
                    await expect(badge).toHaveCSS('color', rgb(variables[`--nebula-boolean-${state}-color`]));
                    await expect(badge).toHaveCSS('background-color', rgb(variables[`--nebula-boolean-${state}-bg`]));
                    await expect(badge.locator('svg')).toHaveAttribute('aria-hidden', 'true');
                }
                const row = grid.locator('tbody > tr').first();
                await expect(row).toHaveCSS('background-color', rgb(variables['--nebula-grid-row-alt-bg']));
            });
        }
    }
});
