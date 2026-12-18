import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Conditional rows of admin#36: controls core shows only with certain data or config, which the
 * read-only audit could not see. Each test clicks the rebuilt control and proves core's
 * controller took the call.
 */

/**
 * Opens New Order on the billing address panel for the first customer the order grid offers.
 *
 * @param {Page} page The admin page.
 * @returns {Promise<void>}
 */
async function openNewOrderAddress(page: Page): Promise<void> {
    await page.goto(adminUrl('sales/order_create/start/'), { waitUntil: 'domcontentloaded' });
    const customer = page.locator('tbody tr').filter({ hasText: '@' }).first();
    test.skip(await customer.count() === 0, 'New Order offers no customer to start from.');

    await customer.click();
    await page.waitForURL(/order_create\/index/);
}

test('Validate VAT Number on New Order posts the country and number and prints the answer', async ({ page }) => {
    await openNewOrderAddress(page);

    let body = '';
    await page.route('**/system_config_validatevat/validateAdvanced/**', async (route) => {
        body = route.request().postData() ?? '';
        await route.fulfill({ json: { valid: true, group: null, success: true } });
    });

    const billing = page.locator('details', { has: page.locator('[name="order[billing_address][vat_id]"]') }).first();
    if (!(await billing.evaluate((el: HTMLDetailsElement) => el.open))) {
        await billing.locator('summary').click();
    }
    await billing.locator('[name="order[billing_address][country_id]"]').selectOption('NL');
    await billing.locator('[name="order[billing_address][vat_id]"]').fill('NL123456789B01');
    await billing.getByRole('button', { name: 'Validate VAT Number' }).click();

    await expect(billing.locator('.nebula-vat-result')).toHaveText('The VAT ID is valid.');
    const params = new URLSearchParams(body);
    expect(params.get('country')).toBe('NL');
    expect(params.get('vat')).toBe('NL123456789B01');
    expect(params.get('form_key')).toBeTruthy();
});
