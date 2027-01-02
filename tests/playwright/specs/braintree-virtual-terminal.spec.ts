import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Braintree's virtual terminal is removed under Nebula (admin#36): its Take Payment button needs
 * RequireJS and could never do anything.
 */
test.describe('Braintree virtual terminal', () => {
    for (const route of ['braintree/virtual', 'braintree/virtual/index', 'braintree/virtual/save']) {
        test(`${route} answers not found`, async ({ page }) => {
            const response = await page.goto(adminUrl(route));

            expect(response?.status()).toBe(404);
            await expect(page.getByRole('button', { name: 'Take Payment' })).toHaveCount(0);
        });
    }

    test('the menu does not offer it', async ({ page }) => {
        await page.goto(adminUrl('admin/dashboard'));

        await expect(page.locator('a[href*="/sales/order"]').first()).toBeAttached();
        await expect(page.locator('a[href*="braintree/virtual"]')).toHaveCount(0);
    });
});
