import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { currentMessages } from '../support/admin-messages';

/**
 * The category tree's Root button must open an empty form. Reopening the default category instead
 * let a save rename it.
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
        if (!created) return;
        await page.goto(adminUrl('admin/dashboard/'), { waitUntil: 'domcontentloaded' });
        const formKey = await page.evaluate(() => (window as unknown as { FORM_KEY: string }).FORM_KEY);
        await page.request.post(adminUrl('catalog/category/delete/'), { form: { form_key: formKey, id: created } });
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
            await expect.poll(async () => (await currentMessages(page)).join(' '), { timeout: 20_000, intervals: [100] })
                .toContain('You saved the category.');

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
