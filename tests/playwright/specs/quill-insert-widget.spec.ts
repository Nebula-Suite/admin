import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

/** Insert Widget in the editor toolbar, which replaced core's widget modal (admin#26). */
const WIDGET = 'Magento\\Catalog\\Block\\Product\\Widget\\NewWidget';

test('Insert Widget puts the chosen widget in the content', async ({ page }) => {
    await page.goto(adminUrl('cms/block/new/'), { waitUntil: 'domcontentloaded' });
    await page.getByRole('navigation', { name: 'Section Tabs' })
        .getByRole('button', { name: 'Content', exact: true }).click();
    const host = page.locator('[x-data*="nebulaField_quill"]').first();
    await host.locator('button.ql-widget').click();

    const dialog = page.getByRole('dialog').filter({ hasText: 'Widget Type' });
    const insert = dialog.getByRole('button', { name: 'Insert Widget', exact: true });
    await expect(insert).toBeDisabled();
    await dialog.locator('#nebula-directive-widget-type').selectOption(WIDGET);
    await insert.click();

    await expect(dialog).toBeHidden();
    await expect.poll(() => host.evaluate((element) => [...element.querySelectorAll('input, textarea')]
        .map((control) => (control as HTMLInputElement).value).join(' '))).toContain('{{widget type=');
});
