import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';
import { postDelete } from '../support/cleanup';

/**
 * The address dialog of the customer form (admin#26). Its Add Address only puts the address on the
 * page, the customer's own Save stores it, so the address is read back from a fresh page.
 */
test('an address added in the dialog is stored with the customer', async ({ page }) => {
    const stamp = String(Date.now());
    let id = '';

    try {
        await page.goto(adminUrl('customer/index/new'), { waitUntil: 'domcontentloaded' });
        await page.locator('#nebula-eav-firstname').fill('Pw');
        await page.locator('#nebula-eav-lastname').fill('Address');
        await page.locator('#nebula-eav-email').fill(`pw-address-${stamp}@example.com`);
        await page.locator('summary', { hasText: 'Account Settings' }).click();
        await page.locator('#nebula-eav-website_id').selectOption({ label: 'Main Website' });
        await page.locator('#nebula-eav-group_id').selectOption({ label: 'General' });

        await page.getByRole('button', { name: 'Add Address' }).filter({ visible: true }).click();
        const dialog = page.getByRole('dialog', { name: 'Add Address' });
        const add = dialog.getByRole('button', { name: 'Add Address' });
        await dialog.getByLabel('First Name').fill('Pw');
        await dialog.getByLabel('Last Name').fill('Address');
        await dialog.getByLabel('Phone').fill('0123456789');
        await dialog.getByLabel('Street Address').fill(`Teststraat ${stamp}`);
        await dialog.getByLabel('City').fill('Utrecht');
        await dialog.getByLabel('ZIP/Postal Code').fill('3511 AB');
        await expect(add, 'a country is required').toBeDisabled();
        await dialog.getByLabel('Country').selectOption('NL');
        await dialog.getByLabel('Set as Default Billing').check();
        await add.click();
        await expect(dialog).toBeHidden();

        await page.getByRole('button', { name: 'Save & Continue', exact: true }).first().click();
        await expect(page).toHaveURL(/customer\/index\/edit\/id\/\d+/);
        id = page.url().match(/\/id\/(\d+)/)![1];

        await page.goto(adminUrl(`customer/index/edit/id/${id}/`), { waitUntil: 'domcontentloaded' });
        const card = page.locator('.nebula-option-card', { hasText: `Teststraat ${stamp}` });
        await expect(card).toContainText('Utrecht');
        await expect(card).toContainText('3511 AB');
        await expect(card.getByText('Default Billing', { exact: true })).toBeVisible();
        await expect(card.getByText('Default Shipping', { exact: true })).toBeHidden();
    } finally {
        if (id) {
            await postDelete(page, `customer/index/delete/id/${id}/`, { id });
        }
    }
});
