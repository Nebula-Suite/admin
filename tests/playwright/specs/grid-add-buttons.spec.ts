import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

/** The Add New button above the grids that replaced a core toolbar whose own button does nothing (admin#26). */
const GRIDS = [
    { route: 'tax/rate/index/', button: 'Add New Tax Rate', field: '#nebula-field-code' },
    { route: 'newsletter/template/index/', button: 'Add New Template', field: '#nebula-field-code' },
    { route: 'admin/email_template/index/', button: 'Add New Template', field: '[data-testid="email-insert-variable"]' },
];

for (const { route, button, field } of GRIDS) {
    test(`${button} on ${route} opens an empty form`, async ({ page }) => {
        await page.goto(adminUrl(route), { waitUntil: 'domcontentloaded' });
        const add = page.getByRole('link', { name: button, exact: true });
        await expect(add).toHaveCount(1);
        await add.click();
        await expect(page.locator(field).first()).toBeVisible();
    });
}
