import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

test('Flush Cache Storage asks with a Confirm button, not Delete', async ({ page }) => {
    await page.goto(adminUrl('admin/cache/index'), { waitUntil: 'domcontentloaded' });
    await page.getByRole('button', { name: 'Flush Cache Storage', exact: true }).click();

    const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('button', { name: 'Confirm', exact: true })).toBeVisible();
    await expect(dialog.getByRole('button', { name: 'Delete' })).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Cancel', exact: true }).click();
});

test('New Attribute Set shows its title once', async ({ page }) => {
    await page.goto(adminUrl('catalog/product_set/add'), { waitUntil: 'domcontentloaded' });

    await expect(page.getByRole('heading', { name: 'New Attribute Set', exact: true })).toHaveCount(1);
});
