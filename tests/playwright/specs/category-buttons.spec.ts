import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { expectMessage } from '../support/admin-messages';
import { postDelete } from '../support/cleanup';

/**
 * The category tree's Subcategory button, and the Delete that removes what it made. The Root button
 * is not covered: it reloads Default Category and opens no new form.
 */
const DEFAULT_CATEGORY = 2;

/**
 * Fills the name on the open category form, saves, and returns the new category's id.
 *
 * @param {Page} page The admin page, on an unsaved category form.
 * @param {string} name The category name.
 * @returns {Promise<string>} The saved category id.
 */
async function saveNewCategory(page: Page, name: string): Promise<string> {
    await page.locator('#nebula-eav-name').fill(name);
    await page.locator('button[data-nebula-save-action]').last().click();
    await expectMessage(page, 'You saved the category.');
    await expect(page).toHaveURL(/catalog\/category\/edit\/(store\/\d+\/)?id\/\d+/);
    return page.url().match(/\/id\/(\d+)/)![1];
}

/**
 * Deletes the open category through the toolbar button and its confirmation.
 *
 * @param {Page} page The admin page, on a saved category form.
 * @returns {Promise<void>}
 */
async function deleteOpenCategory(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Delete', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: /^(Delete|OK|Confirm)$/ }).click();
    await expectMessage(page, 'You deleted the category.');
}

test.describe('Category buttons', () => {
    let created = '';

    test.afterEach(async ({ page }) => {
        if (created) {
            await postDelete(page, 'catalog/category/delete/', { id: created });
            created = '';
        }
    });

    test('Subcategory creates a category under the open one, and Delete removes it', async ({ page }) => {
        const name = `Pw child ${Date.now()}`;
        await page.goto(adminUrl(`catalog/category/edit/id/${DEFAULT_CATEGORY}/`), { waitUntil: 'domcontentloaded' });

        await page.getByRole('link', { name: 'Subcategory' }).click();
        await expect(page).toHaveURL(new RegExp(`/parent/${DEFAULT_CATEGORY}/`));
        const id = await saveNewCategory(page, name);
        expect(id).not.toBe(String(DEFAULT_CATEGORY));
        created = id;

        await page.goto(adminUrl(`catalog/category/edit/id/${id}/`), { waitUntil: 'domcontentloaded' });
        await expect(page.locator('#nebula-eav-name')).toHaveValue(name);
        await deleteOpenCategory(page);

        await page.goto(adminUrl(`catalog/category/edit/id/${id}/`), { waitUntil: 'domcontentloaded' });
        await expect(page.locator('#nebula-eav-name')).not.toHaveValue(name);
    });
});
