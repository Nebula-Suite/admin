import { test, expect, type Locator, type Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import path from 'path';
import { adminUrl } from '../support/env';

/**
 * The buttons that make an order's documents (admin#26): Update Qty's and Submit Invoice,
 * Update Qty's and Refund Offline, Add Tracking Number and Submit Shipment.
 *
 * One order goes through all of them in turn. Results are read from the page after a reload, not
 * from the success message: workers share one admin session, so another test's page can render that
 * message first.
 */

const FIXTURE = path.resolve(__dirname, '../fixtures/sales-documents.php');

/**
 * Runs the order fixture.
 *
 * @param {string[]} args The mode and its argument.
 * @returns {string} What the fixture printed.
 */
function fixture(...args: string[]): string {
    return execFileSync('php', [FIXTURE, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
}

/**
 * Lowers the quantity to 1 and clicks Update Qty's, which redraws the items from the server.
 *
 * @param {Page} page The new invoice or new credit memo page.
 * @param {RegExp} route The controller the button must post to.
 * @returns {Promise<void>}
 */
async function updateQuantity(page: Page, route: RegExp): Promise<void> {
    const quantity = page.locator('input.qty-input').first();
    await expect(quantity).toHaveValue('2');
    await quantity.fill('1');
    await quantity.blur();

    const [response] = await Promise.all([
        page.waitForResponse((candidate) => route.test(candidate.url())),
        page.getByRole('button', { name: "Update Qty's", exact: true }).first().click(),
    ]);
    expect(response.request().method()).toBe('POST');
    expect(response.status()).toBe(200);
    await expect(quantity).toHaveValue('1');
}

/**
 * Clicks a submit button and waits for the order page its save redirects to.
 *
 * @param {Page} page The document's create page.
 * @param {Locator} button The submit button.
 * @param {RegExp} route The save controller.
 * @returns {Promise<void>}
 */
async function submitDocument(page: Page, button: Locator, route: RegExp): Promise<void> {
    const [response] = await Promise.all([
        page.waitForResponse((candidate) => route.test(candidate.url())),
        page.waitForURL(/order\/view\//, { waitUntil: 'domcontentloaded' }),
        button.click(),
    ]);
    expect(response.request().method()).toBe('POST');
    expect(response.status(), 'the save redirects').toBe(302);
}

test.describe('Documents made from an order', () => {
    test.describe.configure({ mode: 'serial' });

    let orderId = '';

    test.beforeAll(() => {
        orderId = fixture('setup');
    });

    test.afterAll(() => {
        if (orderId) {
            fixture('teardown', orderId);
        }
    });

    test("New Invoice: Update Qty's redraws the items, Submit Invoice invoices them", async ({ page }) => {
        await page.goto(adminUrl(`sales/order_invoice/new/order_id/${orderId}/`), { waitUntil: 'domcontentloaded' });
        await updateQuantity(page, /order_invoice\/updateQty\//);
        await submitDocument(page, page.getByRole('button', { name: 'Submit Invoice', exact: true }), /order_invoice\/save\//);
        await expect(page.locator('.nebula-order-view').getByText(/Invoiced\s*1\b/).first()).toBeVisible();
    });

    test("New Credit Memo: Update Qty's redraws the items, Refund Offline refunds them", async ({ page }) => {
        // The second invoice makes two pieces refundable, so there is a quantity to lower.
        await page.goto(adminUrl(`sales/order_invoice/new/order_id/${orderId}/`), { waitUntil: 'domcontentloaded' });
        await submitDocument(page, page.getByRole('button', { name: 'Submit Invoice', exact: true }), /order_invoice\/save\//);

        await page.goto(adminUrl(`sales/order_creditmemo/new/order_id/${orderId}/`), { waitUntil: 'domcontentloaded' });
        await page.getByRole('button', { name: 'Refund', exact: true }).first().click();
        await updateQuantity(page, /order_creditmemo\/updateQty\//);
        await submitDocument(page, page.getByRole('button', { name: 'Refund Offline', exact: true }), /order_creditmemo\/save\//);
        await expect(page.locator('.nebula-order-view').getByText(/Refunded\s*1\b/).first()).toBeVisible();
    });

    test('New Shipment: Add Tracking Number adds a row that Submit Shipment saves', async ({ page }) => {
        await page.goto(adminUrl(`admin/order_shipment/new/order_id/${orderId}/`), { waitUntil: 'domcontentloaded' });
        const number = page.locator('#track_row_container [data-track-field="number"]');
        await expect(number).toHaveCount(0);
        await page.getByRole('button', { name: 'Add Tracking Number', exact: true }).click();
        await expect(number).toHaveCount(1);
        await page.locator('#track_row_container [data-track-field="title"]').fill('Playwright carrier');
        await number.fill('PW-TRACK-1');
        await submitDocument(page, page.getByRole('button', { name: 'Submit Shipment', exact: true }), /order_shipment\/save\//);

        await page.goto(adminUrl(`admin/order_shipment/view/shipment_id/${fixture('shipment', orderId)}/`), { waitUntil: 'domcontentloaded' });
        await expect(page.getByText('PW-TRACK-1', { exact: true }).first()).toBeVisible();
    });
});
