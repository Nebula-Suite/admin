import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { expectMessage } from '../support/admin-messages';
import { postDelete } from '../support/cleanup';

/**
 * The category tree's Root button must open an empty form, as reopening the default category let a
 * save rename it. Subcategory must save under the category it was clicked on.
 */
const DEFAULT_CATEGORY = 2;

const STARTING_POINTS = [
    { from: 'with no category chosen', route: 'catalog/category/index/' },
    { from: 'with a category open', route: `catalog/category/edit/id/${DEFAULT_CATEGORY}/` },
    { from: 'with a store view selected', route: `catalog/category/edit/store/1/id/${DEFAULT_CATEGORY}/` },
];

/**
 * Reads the default category's name from its own edit form.
 *
 * @param {Page} page The admin page.
 * @returns {Promise<string>} The name.
 */
async function defaultCategoryName(page: Page): Promise<string> {
    await page.goto(adminUrl(`catalog/category/edit/id/${DEFAULT_CATEGORY}/`), { waitUntil: 'domcontentloaded' });
    return page.locator('#nebula-eav-name').inputValue();
}

test.describe('Category Root button', () => {
    test.describe.configure({ mode: 'serial' });

    let created = '';

    test.afterEach(async ({ page }) => {
        if (created) await postDelete(page, 'catalog/category/delete/', { id: created });
        created = '';
    });

    for (const { from, route } of STARTING_POINTS) {
        test(`creates a new root category ${from}`, async ({ page }) => {
            const before = await defaultCategoryName(page);
            const name = `Pw root ${Date.now()}`;
            await page.goto(adminUrl(route), { waitUntil: 'domcontentloaded' });

            await page.getByRole('link', { name: 'Root', exact: true }).click();
            // Checked before typing: saving a filled form here would rename that category.
            await expect(page.locator('#nebula-eav-name')).toHaveValue('');
            await page.locator('#nebula-eav-name').fill(name);
            await page.locator('button[data-nebula-save-action]').last().click();
            await expectMessage(page, 'You saved the category.');

            await expect(page).toHaveURL(/catalog\/category\/edit\/(store\/\d+\/)?id\/\d+/);
            const id = page.url().match(/\/id\/(\d+)/)![1];
            expect(id).not.toBe(String(DEFAULT_CATEGORY));
            created = id;
            await page.goto(adminUrl(`catalog/category/edit/id/${id}/`), { waitUntil: 'domcontentloaded' });
            await expect(page.locator('#nebula-eav-name')).toHaveValue(name);
            expect(await defaultCategoryName(page)).toBe(before);
        });
    }
});

test.describe('Category Subcategory button', () => {
    let created = '';

    test.afterEach(async ({ page }) => {
        if (created) await postDelete(page, 'catalog/category/delete/', { id: created });
        created = '';
    });

    test('saves under the open category, and Delete removes it', async ({ page }) => {
        const name = `Pw child ${Date.now()}`;
        await page.goto(adminUrl(`catalog/category/edit/id/${DEFAULT_CATEGORY}/`), { waitUntil: 'domcontentloaded' });

        await page.getByRole('link', { name: 'Subcategory' }).click();
        await expect(page).toHaveURL(new RegExp(`/parent/${DEFAULT_CATEGORY}/`));
        await page.locator('#nebula-eav-name').fill(name);
        await page.locator('button[data-nebula-save-action]').last().click();
        await expectMessage(page, 'You saved the category.');
        await expect(page).toHaveURL(/catalog\/category\/edit\/(store\/\d+\/)?id\/\d+/);
        created = page.url().match(/\/id\/(\d+)/)![1];

        await page.goto(adminUrl(`catalog/category/edit/id/${created}/`), { waitUntil: 'domcontentloaded' });
        await expect(page.locator(`[data-parent-id="${DEFAULT_CATEGORY}"] > [data-cat-id="${created}"]`).first()).toBeAttached();

        await page.getByRole('button', { name: 'Delete', exact: true }).click();
        await page.getByRole('dialog').getByRole('button', { name: /^(Delete|OK|Confirm)$/ }).click();
        await expectMessage(page, 'You deleted the category.');
        await expect(page.locator(`[data-cat-id="${created}"]`)).toHaveCount(0);
        created = '';
    });
});
