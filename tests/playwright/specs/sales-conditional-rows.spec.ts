import { test, expect, type Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import path from 'path';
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
    await expect(customer, 'New Order offered no customer to start from.').toBeVisible();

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

    await expect(billing.locator('.nebula-inline-result')).toHaveText('The VAT ID is valid.');
    const params = new URLSearchParams(body);
    expect(params.get('country')).toBe('NL');
    expect(params.get('vat')).toBe('NL123456789B01');
    expect(params.get('form_key')).toBeTruthy();

    await billing.locator('[name="order[billing_address][vat_id]"]').fill('NL1');
    await expect(billing.locator('.nebula-inline-result'), 'the answer was for another number').toBeHidden();
});

const GIFT_FIXTURE = path.resolve(__dirname, '../fixtures/order-gift-message.php');

/**
 * Runs the gift message fixture and returns its output.
 *
 * @param {string[]} args The fixture mode and its arguments.
 * @returns {string}
 */
function runGiftFixture(args: string[]): string {
    return execFileSync('php', [GIFT_FIXTURE, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
}

test.describe('gift message on the order view', () => {
    test.describe.configure({ mode: 'serial' });

    let orderId = 0;
    let previous = '-';

    test.beforeAll(() => {
        const seeded = JSON.parse(runGiftFixture(['setup']).trim().split('\n').pop() ?? '') as {
            orderId: number;
            previous: string;
        };
        orderId = seeded.orderId;
        previous = seeded.previous;
    });

    test.afterAll(() => {
        runGiftFixture(['teardown', String(orderId), previous]);
    });

    test('Save Gift Message stores the message through core and it is there after a reload', async ({ page }) => {
        const view = adminUrl(`sales/order/view/order_id/${orderId}/`);
        await page.goto(view, { waitUntil: 'domcontentloaded' });

        const panel = page.locator('#order-gift-message');
        await expect(panel).toBeVisible();
        await panel.getByLabel('From Name').fill('Ruud');
        await panel.getByLabel('To Name').fill('Veronica');
        await panel.getByLabel('Message').fill('Happy birthday');

        const posted = page.waitForResponse((response) => response.request().method() === 'POST'
            && /order_view_giftmessage\/save/.test(response.url()));
        await panel.getByRole('button', { name: 'Save Gift Message' }).click();
        expect((await posted).status()).toBe(200);
        await expect(panel.getByRole('status')).toHaveText('You saved the gift card message.');

        await page.goto(view, { waitUntil: 'domcontentloaded' });
        await expect(page.locator('#order-gift-message').getByLabel('To Name')).toHaveValue('Veronica');
        await expect(page.locator('#order-gift-message').getByLabel('Message')).toHaveValue('Happy birthday');
    });
});
