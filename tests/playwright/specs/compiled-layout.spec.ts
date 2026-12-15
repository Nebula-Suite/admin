import { test, expect } from '@playwright/test';
import { adminUrl, env } from '../support/env';

// These check computed layout, since a successful asset request and visible
// markup both passed when the packaged CSS omitted the module utilities.
test.describe('Compiled admin assets', () => {
    let errors: string[];
    test.beforeEach(async ({ page }) => {
        errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('response', response => {
            if (['script', 'stylesheet'].includes(response.request().resourceType()) && !response.ok()) {
                errors.push(`${response.status()} ${response.url()}`);
            }
        });
    });
    test.afterEach(() => expect(errors).toEqual([]));

    test('product fields keep their label and two-column control beside each other', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 1000 });
        await page.goto(adminUrl('catalog/product/new/set/4/type/simple/'));
        const row = page.locator('.grid-cols-3:visible').filter({ has: page.locator('label') }).first();
        await expect(row).toBeVisible();
        const columns = await row.evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' '));
        expect(columns).toHaveLength(3);
        await expect(row.locator(':scope > .col-span-2')).toHaveCSS('grid-column-start', 'span 2');
        await expect(row.locator(':scope > .col-span-2')).toHaveCSS('grid-column-end', 'span 2');
        const label = await row.locator(':scope > label').boundingBox();
        const control = await row.locator(':scope > .col-span-2').boundingBox();
        expect(label).not.toBeNull();
        expect(control).not.toBeNull();
        expect(control!.x).toBeGreaterThan(label!.x + label!.width);
        expect(Math.abs(control!.y - label!.y)).toBeLessThan(5);
    });

    test('attribute groups use two desktop panels, stack on mobile, and initialise JavaScript', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 1000 });
        await page.goto(adminUrl('catalog/product_set/edit/id/4/'));
        const groups = page.getByRole('heading', { name: 'Attribute Groups', exact: true });
        await expect(groups).toBeVisible();
        const panels = page.locator('.grid').filter({ has: groups }).first();
        expect(await panels.evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' '))).toHaveLength(2);

        await page.getByRole('button', { name: 'Collapse all', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Expand all', exact: true })).toBeVisible();

        await page.setViewportSize({ width: 390, height: 844 });
        expect(await panels.evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' '))).toHaveLength(1);
    });

    test('grid JavaScript toggles column visibility', async ({ page }) => {
        await page.goto(adminUrl(env.gridRoute));
        const grid = page.locator('[id^="nebula-grid-"]').first();
        const column = grid.locator('thead th[data-col="title"]').first();
        await expect(column).toBeVisible();
        await grid.getByRole('button', { name: 'Choose columns', exact: true }).click();
        const checkbox = grid.getByRole('checkbox', { name: 'Title', exact: true });
        await checkbox.uncheck();
        await expect(column).toBeHidden();
        await checkbox.check();
        await expect(column).toBeVisible();
    });
});
