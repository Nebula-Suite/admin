import { test, expect, type Locator, type Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import path from 'path';
import { waitForMessages } from '../support/admin-messages';
import { adminUrl } from '../support/env';

/**
 * Create Order's toolbar buttons (admin#36).
 *
 * Core asks for `order.submit()` on Submit Order and `deleteConfirm(...)` on Cancel. Nebula's
 * `widget/button.phtml` drops inline handlers, so both rendered and did nothing. Each test clicks
 * the toolbar button and proves it acted: Submit Order posts the order form, Cancel asks first and
 * then empties the quote.
 *
 * Needs the customer and the product `fixtures/seed.php` creates.
 */

const CUSTOMER_EMAIL = 'nebula-playwright-customer@example.com';
const PRODUCT_SKU = 'nebula-pw-product';
const ORDER_FIXTURE = path.resolve(__dirname, '../fixtures/order-place.php');

/**
 * @param {string[]} args The fixture's arguments.
 * @returns {string} What the fixture printed.
 */
function orderFixture(...args: string[]): string {
    return execFileSync('php', [ORDER_FIXTURE, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
}

/**
 * @param {Page} page The admin page, on Create Order.
 * @returns {Locator} One remove button per item in the order.
 */
function cartRemoveButtons(page: Page): Locator {
    return page.locator('.nebula-cart').getByRole('button', { name: 'Remove item' });
}

/**
 * Opens Create Order for the seeded customer, answering the store question when one is asked.
 *
 * @param {Page} page The admin page.
 * @returns {Promise<void>}
 */
async function openOrderForSeededCustomer(page: Page): Promise<void> {
    await page.goto(adminUrl('customer/index/'), { waitUntil: 'domcontentloaded' });
    const editLink = page.locator('tr', { hasText: CUSTOMER_EMAIL }).locator('a[href*="customer/index/edit"]').first();
    await expect(editLink, `No customer ${CUSTOMER_EMAIL}: run fixtures/seed.php first.`).toBeAttached();
    const customerId = (await editLink.getAttribute('href'))?.match(/\/id\/(\d+)/)?.[1] ?? '';

    await page.goto(adminUrl(`sales/order_create/start/customer_id/${customerId}`), { waitUntil: 'domcontentloaded' });

    const storePicker = page.locator('a[href*="order_create/index/store_id"]').first();
    if (await storePicker.isVisible()) {
        await storePicker.click();
        await page.waitForLoadState('domcontentloaded');
    }

    await expect(page.locator('.nebula-order-grid')).toBeVisible();
}

/**
 * Puts the seeded product into the order in progress through the product picker.
 *
 * @param {Page} page The admin page, on Create Order.
 * @returns {Promise<void>}
 */
async function addSeededProduct(page: Page): Promise<void> {
    await addProductWithoutWaiting(page);
    await expect(cartRemoveButtons(page)).toHaveCount(1);
    await expect(page.locator('.nebula-cart').getByText(PRODUCT_SKU, { exact: true })).toBeVisible();
}

/**
 * Picks the seeded product and presses Add to Order, without waiting for the save.
 *
 * @param {Page} page The admin page, on Create Order.
 * @returns {Promise<void>}
 */
async function addProductWithoutWaiting(page: Page): Promise<void> {
    const picker = page.locator('.nebula-order-add-products');
    await picker.getByRole('button', { name: 'Add Products' }).click();
    const search = picker.getByRole('textbox', { name: 'Search', exact: true });
    await search.fill(PRODUCT_SKU);
    await picker.locator('.nebula-picker-row', { hasText: PRODUCT_SKU }).click();
    await picker.getByRole('button', { name: 'Done' }).click();
    await picker.getByRole('button', { name: 'Add to Order' }).click();
}

/**
 * Empties whatever an earlier run left in the order in progress.
 *
 * @param {Page} page The admin page, on Create Order.
 * @returns {Promise<void>}
 */
async function emptyCart(page: Page): Promise<void> {
    const rows = cartRemoveButtons(page);
    for (let left = await rows.count(); left > 0; left--) {
        await rows.first().click();
        await expect(rows).toHaveCount(left - 1);
    }
}

test.describe('Create Order toolbar', () => {
    // Every test works on the same admin session quote.
    test.describe.configure({ mode: 'serial' });

    let previous = '';
    let orderId = '';

    test.beforeAll(() => {
        ({ previous } = JSON.parse(orderFixture('setup')) as { previous: string });
    });

    test.afterAll(() => {
        orderFixture('teardown', previous, orderId);
    });

    test('Submit Order places the order and opens it', async ({ page }) => {
        await openOrderForSeededCustomer(page);
        await emptyCart(page);
        await addSeededProduct(page);

        // A panel save still in flight re-renders Create Order and takes the success message with it.
        const busy = page.locator('.nebula-order-busy');

        const shipping = page.locator('#nebula-shipping-method-panel');
        const rate = shipping.getByRole('button', { name: 'Flat Rate' });
        if (!await rate.isVisible()) {
            await shipping.getByRole('button', { name: 'Get shipping rates' }).click();
        }
        await rate.click();
        await expect(rate).toHaveClass(/is-sel/);
        await expect(busy).toHaveCount(0);

        const payment = page.locator('#nebula-payment-method-panel')
            .getByRole('button', { name: 'Check / Money order' });
        await payment.click();
        await expect(payment).toHaveClass(/is-sel/);
        await expect(busy).toHaveCount(0);

        await page.locator('#submit_order_top_button').click();
        const said = waitForMessages(page);
        await page.waitForURL(/sales\/order\/view\/order_id\/\d+/);
        orderId = page.url().match(/order_id\/(\d+)/)?.[1] ?? '';

        expect(await said).toEqual(expect.arrayContaining([expect.stringContaining('You created the order.')]));
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(/#\d{9}/);
    });

    test('Submit Order waits while a panel is saving', async ({ page }) => {
        await openOrderForSeededCustomer(page);
        await emptyCart(page);

        // Hold the panel save's answer back until the buttons have been tried.
        let answer = (): void => {};
        const held = new Promise<void>((resolve) => {
            answer = resolve;
        });
        await page.route(/\/order_?create\/(?!save\/)/i, async (route) => {
            if (route.request().method() === 'POST') await held;
            await route.continue();
        });
        const posted: string[] = [];
        page.on('request', (request) => {
            if (/sales\/order_create\/save\//.test(request.url())) posted.push(request.url());
        });

        const toolbar = page.locator('#submit_order_top_button');
        const rail = page.locator('#nebula-order-rail').getByRole('button', { name: 'Submit Order' });
        const saving = page.waitForRequest((request) => request.method() === 'POST'
            && /\/order_?create\//i.test(request.url()));
        await addProductWithoutWaiting(page);
        await saving;

        for (const button of [toolbar, rail]) {
            await expect(button).toHaveAttribute('aria-disabled', 'true');
        }
        await toolbar.focus();
        await page.keyboard.press('Enter');
        await expect(toolbar).toBeFocused();
        expect(posted).toEqual([]);

        answer();

        await expect(cartRemoveButtons(page)).toHaveCount(1);
        for (const button of [toolbar, rail]) {
            await expect(button).not.toHaveAttribute('aria-disabled', 'true');
        }
        await expect(toolbar).toBeFocused();
        await emptyCart(page);
    });

    test('Cancel asks first, then cancels the order in progress', async ({ page }) => {
        await openOrderForSeededCustomer(page);
        await emptyCart(page);
        await addSeededProduct(page);

        const cancel = page.locator('#reset_order_top_button');
        await expect(cancel).toBeVisible();

        await cancel.click();
        const dialog = page.getByRole('dialog').filter({ hasText: 'Are you sure you want to cancel this order?' });
        await expect(dialog).toBeVisible();

        const cancelled = page.waitForRequest((request) => /sales\/order_create\/cancel/.test(request.url()));
        await dialog.locator('[data-nebula-confirm-confirm]').click();
        await cancelled;

        // Core clears the session quote and starts over, which is the customer picker again.
        await expect(page.locator('#order-customer-selector')).toBeVisible();
        await expect(page.locator('.nebula-order-grid')).toBeHidden();

        await openOrderForSeededCustomer(page);
        await expect(page.getByText('No products in this order yet.')).toBeVisible();
    });

    test('the customer activity sidebar and its dead buttons are gone', async ({ page }) => {
        await openOrderForSeededCustomer(page);

        await expect(page.locator('#order-sidebar')).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Clear Shopping Cart' })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Update Changes' })).toHaveCount(0);
    });
});
