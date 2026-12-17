import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Create Order's toolbar buttons (admin#36).
 *
 * Core asks for `order.submit()` on Submit Order and `deleteConfirm(...)` on Cancel. Nebula's
 * `widget/button.phtml` drops inline handlers, so both rendered and did nothing. Each test clicks
 * the toolbar button and proves it acted: Submit Order posts the order form, Cancel asks first and
 * then empties the quote.
 *
 * Needs the customer `fixtures/seed.php` creates.
 */

const CUSTOMER_EMAIL = 'nebula-playwright-customer@example.com';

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

test.describe('Create Order toolbar', () => {
    test('Submit Order posts the order form', async ({ page }) => {
        await openOrderForSeededCustomer(page);

        const submit = page.locator('#submit_order_top_button');
        await expect(submit).toBeVisible();

        const posted = page.waitForRequest((request) => request.method() === 'POST'
            && /sales\/order_create\/save/.test(request.url()));
        await submit.click();

        const request = await posted;
        expect(request.postData() ?? '').toContain('form_key');
    });

    test('Cancel asks first, then cancels the order in progress', async ({ page }) => {
        await openOrderForSeededCustomer(page);

        const cancel = page.locator('#reset_order_top_button');
        await expect(cancel).toBeVisible();

        await cancel.click();
        const dialog = page.getByRole('dialog').filter({ hasText: 'Are you sure you want to cancel this order?' });
        await expect(dialog).toBeVisible();

        const cancelled = page.waitForRequest((request) => /sales\/order_create\/cancel/.test(request.url()));
        await dialog.locator('[data-nebula-confirm-confirm]').click();
        await cancelled;

        // Core clears the session quote and starts over, which is the customer picker again.
        await page.waitForURL(/order_create\/index/);
        await expect(page.locator('#order-customer-selector')).toBeVisible();
        await expect(page.locator('.nebula-order-grid')).toBeHidden();
    });

    test('the customer activity sidebar and its dead buttons are gone', async ({ page }) => {
        await openOrderForSeededCustomer(page);

        await expect(page.locator('#order-sidebar')).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Clear Shopping Cart' })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Update Changes' })).toHaveCount(0);
    });
});
