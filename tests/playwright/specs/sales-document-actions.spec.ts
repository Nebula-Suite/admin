import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Actions on the invoice, credit memo and shipment views (admin#36).
 *
 * Nebula renders these pages itself, so core's toolbar never reaches them: Send Email and the
 * shipment's tracking Add and Delete were simply gone. Each test clicks the rebuilt control and
 * proves core's controller ran.
 *
 * Needs an order with an invoice, a shipment and a credit memo; the tests skip without one.
 */

/**
 * Opens the first document a sales grid links to.
 *
 * @param {Page} page The admin page.
 * @param {string} grid The grid route, such as `sales/invoice/`.
 * @param {string} idParam The view URL's id parameter, such as `invoice_id`.
 * @returns {Promise<void>}
 */
async function openFirstDocument(page: Page, grid: string, idParam: string): Promise<void> {
    await page.goto(adminUrl(grid), { waitUntil: 'networkidle' });
    const link = page.locator(`a[href*="/${idParam}/"]`).first();
    test.skip(await link.count() === 0, `No document in ${grid}: needs an invoiced, shipped and refunded order.`);

    await page.goto((await link.getAttribute('href')) ?? '', { waitUntil: 'domcontentloaded' });
}

/**
 * Clicks Send Email, confirms, and checks core's email controller took the post.
 *
 * The controller answers with a redirect back to the document. Its success message is not
 * asserted: workers share one admin session, so another test's page can render it first.
 *
 * @param {Page} page The admin page.
 * @param {string} label The button's label.
 * @param {RegExp} route The email controller the confirm must post to.
 * @returns {Promise<void>}
 */
async function sendEmail(page: Page, label: string, route: RegExp): Promise<void> {
    await page.getByRole('button', { name: label }).click();

    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();

    const posted = page.waitForResponse((response) => response.request().method() === 'POST'
        && route.test(response.url()));
    await dialog.locator('[data-nebula-confirm-confirm]').click();

    const response = await posted;
    expect(response.request().postData() ?? '').toContain('form_key');
    expect(response.status()).toBe(302);
    expect(response.headers().location ?? '').toMatch(/\/view\//);
}

/**
 * Follows the view's Print link and checks core answered with the PDF.
 *
 * @param {Page} page The admin page, on a document view.
 * @returns {Promise<void>}
 */
async function expectPrintPdf(page: Page): Promise<void> {
    const print = page.locator('[data-nebula-print]');
    await expect(print).toHaveCount(1);

    const response = await page.request.get((await print.getAttribute('href')) ?? '');
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type'] ?? '').toContain('application/pdf');
}

test.describe('Sales document actions', () => {
    test('invoice view prints the invoice', async ({ page }) => {
        await openFirstDocument(page, 'sales/invoice/', 'invoice_id');
        await expectPrintPdf(page);
    });

    test('credit memo view prints the credit memo', async ({ page }) => {
        await openFirstDocument(page, 'sales/creditmemo/', 'creditmemo_id');
        await expectPrintPdf(page);
    });

    test('shipment view prints the packing slip', async ({ page }) => {
        await openFirstDocument(page, 'sales/shipment/', 'shipment_id');
        await expectPrintPdf(page);
    });

    test('invoice view starts a credit memo for a refundable invoice', async ({ page }) => {
        await page.goto(adminUrl('sales/invoice/'), { waitUntil: 'networkidle' });
        const hrefs = await page.locator('a[href*="/invoice_id/"]')
            .evaluateAll((links) => [...new Set(links.map((link) => (link as HTMLAnchorElement).href))]);

        let found = false;
        for (const href of hrefs) {
            await page.goto(href, { waitUntil: 'domcontentloaded' });
            if (await page.locator('[data-nebula-credit-memo]').count() > 0) {
                found = true;
                break;
            }
        }
        test.skip(!found, 'No refundable invoice: needs an invoiced order without a credit memo.');

        // An offline-paid invoice has nothing left to capture.
        await expect(page.locator('[data-nebula-capture]')).toHaveCount(0);

        await Promise.all([
            page.waitForURL(/order_creditmemo\/new\//),
            page.locator('[data-nebula-credit-memo]').click(),
        ]);
        await expect(page.getByRole('heading', { name: /New Credit Memo/ })).toBeVisible();
    });

    test('invoice view resends the invoice email', async ({ page }) => {
        await openFirstDocument(page, 'sales/invoice/', 'invoice_id');
        await sendEmail(page, 'Send Email', /_invoice\/email\//);
    });

    test('credit memo view resends the credit memo email', async ({ page }) => {
        await openFirstDocument(page, 'sales/creditmemo/', 'creditmemo_id');
        await sendEmail(page, 'Send Email', /_creditmemo\/email\//);
    });

    test('shipment view resends the shipment email', async ({ page }) => {
        await openFirstDocument(page, 'sales/shipment/', 'shipment_id');
        await sendEmail(page, 'Send Tracking Information', /order_shipment\/email\//);
    });

    test('shipment view adds and deletes a tracking number', async ({ page }) => {
        await openFirstDocument(page, 'sales/shipment/', 'shipment_id');

        const card = page.locator('#nebula-shipment-tracking');
        const number = `PW-${Date.now()}`;

        await card.getByRole('button', { name: 'Add' }).click();
        await expect(card.locator('[data-nebula-track-error]')).toBeVisible();

        await card.getByLabel('Title').fill('Courier');
        await card.getByLabel('Number').fill(number);
        await Promise.all([
            page.waitForEvent('load'),
            card.getByRole('button', { name: 'Add' }).click(),
        ]);

        const row = page.locator('#nebula-shipment-tracking tbody tr', { hasText: number });
        await expect(row).toBeVisible();

        await row.getByRole('button', { name: 'Delete' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toBeVisible();
        await Promise.all([
            page.waitForEvent('load'),
            dialog.locator('[data-nebula-confirm-confirm]').click(),
        ]);

        await expect(page.locator('#nebula-shipment-tracking tbody tr', { hasText: number })).toHaveCount(0);
    });
});
