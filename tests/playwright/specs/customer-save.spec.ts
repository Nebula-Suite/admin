import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';
import { postDelete } from '../support/cleanup';

/** The customer form's own Save, next to Save & Continue (admin#26). */
test('Save stores the customer and returns to the customer list', async ({ page }) => {
    const stamp = String(Date.now());
    const firstname = page.locator('#nebula-eav-firstname');
    let id = '';

    try {
        await page.goto(adminUrl('customer/index/new'), { waitUntil: 'domcontentloaded' });
        await firstname.fill('Pw');
        await page.locator('#nebula-eav-lastname').fill('Save');
        await page.locator('#nebula-eav-email').fill(`pw-save-${stamp}@example.com`);
        await page.locator('summary', { hasText: 'Account Settings' }).click();
        await page.locator('#nebula-eav-website_id').selectOption({ label: 'Main Website' });
        await page.locator('#nebula-eav-group_id').selectOption({ label: 'General' });
        await page.getByRole('button', { name: 'Save & Continue', exact: true }).first().click();
        await expect(page).toHaveURL(/customer\/index\/edit\/id\/\d+/);
        id = page.url().match(/\/id\/(\d+)/)![1];

        await firstname.fill(`Changed${stamp}`);
        await page.getByRole('button', { name: 'Save', exact: true }).first().click();
        await expect(page).not.toHaveURL(/customer\/index\/(edit|save)/);
        await expect(page.getByLabel('Notifications').getByText('You saved the customer.')).toBeVisible();

        await page.goto(adminUrl(`customer/index/edit/id/${id}/`), { waitUntil: 'domcontentloaded' });
        await expect(firstname).toHaveValue(`Changed${stamp}`);
    } finally {
        if (id) {
            await postDelete(page, `customer/index/delete/id/${id}/`, { id });
        }
    }
});
