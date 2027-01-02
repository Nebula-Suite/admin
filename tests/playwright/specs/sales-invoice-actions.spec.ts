import { test, expect, type Locator, type Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import path from 'path';
import { adminUrl } from '../support/env';
import { PaypalGateway } from '../support/paypal-gateway';

/**
 * Capture, Credit Memo, Void and Cancel on the invoice view, and the online refund that Credit Memo
 * leads to (admin#266). Then Void, Accept Payment and Deny Payment on the order view and Cancel on a
 * billing agreement (admin#36). PayPal runs against a stand-in gateway on this machine, so this does
 * not prove the real PayPal connection.
 *
 * Results are read from the document and the gateway, not from the success message: workers share one
 * admin session, so another test's page can render that message first.
 */

const FIXTURE = path.resolve(__dirname, '../fixtures/sales-invoice.php');

interface Invoices {
    wholeInvoice: number;
    partialInvoice: number;
    cancelInvoice: number;
    cancelOrder: number;
    voidOrder: number;
    acceptOrder: number;
    denyOrder: number;
    agreement: number;
    agreementReference: string;
    certificate: string;
    privateKey: string;
}

/**
 * Runs the fixture and returns its last output line.
 *
 * @param {string[]} args The fixture mode and its argument.
 * @returns {string}
 */
function runFixture(args: string[]): string {
    const out = execFileSync('php', [FIXTURE, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });

    return out.trim().split('\n').pop() ?? '';
}

/**
 * Opens an invoice.
 *
 * @param {Page} page The admin page.
 * @param {number} id The invoice id.
 * @returns {Promise<void>}
 */
async function openInvoice(page: Page, id: number): Promise<void> {
    await page.goto(adminUrl(`sales/invoice/view/invoice_id/${id}/`), { waitUntil: 'domcontentloaded' });
}

/**
 * Opens an order.
 *
 * @param {Page} page The admin page.
 * @param {number} id The order id.
 * @returns {Promise<void>}
 */
async function openOrder(page: Page, id: number): Promise<void> {
    await page.goto(adminUrl(`sales/order/view/order_id/${id}/`), { waitUntil: 'domcontentloaded' });
}

/**
 * Finds a header action by its exact label.
 *
 * @param {Page} page The admin page.
 * @param {string} name The button's label.
 * @returns {Locator}
 */
function action(page: Page, name: string): Locator {
    return page.locator('.nebula-invoice-view, .nebula-order-view, .nebula-billing-agreement-view')
        .getByRole('button', { name, exact: true });
}

/**
 * Opens an action's confirm dialog from the keyboard, backs out, then opens it again and confirms.
 *
 * @param {Page} page The page with the action.
 * @param {string} name The button's label.
 * @param {string} confirm The dialog's confirm label.
 * @param {{method: string, route: RegExp, back?: RegExp}} expected The request the confirm must send,
 *     and the page it leads back to (an invoice by default).
 * @returns {Promise<void>}
 */
async function runAction(
    page: Page,
    name: string,
    confirm: string,
    expected: { method: string; route: RegExp; back?: RegExp },
): Promise<void> {
    const sent: string[] = [];
    page.on('request', (request) => expected.route.test(request.url()) && sent.push(request.method()));
    const dialog = page.getByRole('dialog');

    await action(page, name).press('Enter');
    await expect(dialog).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(action(page, name), 'focus goes back to the button').toBeFocused();
    expect(sent, 'backing out must send nothing').toEqual([]);

    await action(page, name).press('Enter');
    const [response] = await Promise.all([
        page.waitForResponse((candidate) => expected.route.test(candidate.url())),
        page.waitForEvent('domcontentloaded'),
        dialog.getByRole('button', { name: confirm, exact: true }).click(),
    ]);
    expect(sent).toEqual([expected.method]);
    // The page it leads back to has the address it started from, so only the redirect shows it worked.
    expect(response.status(), 'the action redirects').toBe(302);
    await expect(page).toHaveURL(expected.back ?? /_invoice\/view\//);
}

test.describe('Invoice actions', () => {
    test.describe.configure({ mode: 'serial' });

    const gateway = new PaypalGateway();
    let snapshot = '';
    let invoices: Invoices;

    test.beforeAll(async () => {
        const port = await gateway.listen();
        snapshot = runFixture(['setup', String(port)]);
        invoices = JSON.parse(snapshot) as Invoices;
        gateway.secure(invoices.certificate, invoices.privateKey);
    });

    test.afterAll(async () => {
        if (snapshot) {
            runFixture(['teardown', snapshot]);
        }
        await gateway.close();
    });

    test.beforeEach(() => {
        gateway.calls.length = 0;
    });

    test('Capture takes the money for an open invoice', async ({ page }) => {
        await openInvoice(page, invoices.wholeInvoice);
        await expect(page.getByText('Pending', { exact: true })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Credit Memo', exact: true })).toHaveCount(0);

        await runAction(page, 'Capture', 'Capture payment', { method: 'GET', route: /order_invoice\/capture\// });

        expect(gateway.methods()).toEqual(['DoCapture']);
        await expect(page.getByText('Paid', { exact: true })).toBeVisible();
        await expect(action(page, 'Capture')).toHaveCount(0);
        await expect(action(page, 'Cancel')).toHaveCount(0);
    });

    test('Credit Memo offers the online refund, and submitting it refunds', async ({ page }) => {
        await openInvoice(page, invoices.wholeInvoice);
        await page.getByRole('link', { name: 'Credit Memo', exact: true }).click();
        await page.waitForURL(new RegExp(`order_creditmemo/new/.*invoice_id/${invoices.wholeInvoice}/`));

        await page.locator('.nebula-tabs').getByRole('button', { name: 'Refund', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Refund Offline', exact: true })).toBeVisible();
        await page.locator('button.submit-button.refund').click();
        await page.waitForURL(/sales\/order\/view\//);

        expect(gateway.methods()).toEqual(['RefundTransaction']);
        await expect(page.getByText(/We refunded .+ online\./)).toBeVisible();

        await openInvoice(page, invoices.wholeInvoice);
        await expect(page.getByText('Paid', { exact: true })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Credit Memo', exact: true }), 'nothing left to refund').toHaveCount(0);
    });

    test('Void releases what a partly captured order still holds', async ({ page }) => {
        await openInvoice(page, invoices.partialInvoice);
        await expect(action(page, 'Void')).toHaveCount(0);
        await runAction(page, 'Capture', 'Capture payment', { method: 'GET', route: /order_invoice\/capture\// });

        await runAction(page, 'Void', 'Void payment', { method: 'POST', route: /order_invoice\/void\// });

        expect(gateway.methods()).toEqual(['DoCapture', 'DoVoid']);
        await expect(page.getByText('Paid', { exact: true }), 'the captured part stays paid').toBeVisible();
        await expect(action(page, 'Void')).toHaveCount(0);
    });

    test('Cancel cancels an open invoice and frees its items', async ({ page }) => {
        await openInvoice(page, invoices.cancelInvoice);
        await runAction(page, 'Cancel', 'Cancel invoice', { method: 'POST', route: /order_invoice\/cancel\// });

        expect(gateway.methods()).toEqual([]);
        await expect(page.getByText('Canceled', { exact: true })).toBeVisible();
        for (const name of ['Capture', 'Cancel', 'Void']) {
            await expect(action(page, name)).toHaveCount(0);
        }

        await page.goto(adminUrl(`sales/order/view/order_id/${invoices.cancelOrder}/`), { waitUntil: 'domcontentloaded' });
        await expect(page.getByRole('link', { name: 'Invoice', exact: true }), 'the items can be invoiced again').toBeVisible();
    });

    test('Void on an order releases its authorisation', async ({ page }) => {
        await openOrder(page, invoices.voidOrder);

        await runAction(page, 'Void', 'Void payment', {
            method: 'POST',
            route: /order\/voidPayment\//,
            back: /order\/view\//,
        });

        expect(gateway.methods()).toEqual(['DoVoid']);
        await openOrder(page, invoices.voidOrder);
        await expect(action(page, 'Void'), 'nothing left to void').toHaveCount(0);
    });

    // Magento looks the payment up (I) and authorises it again (A) to accept it, and denies it without a call.
    for (const review of [
        { name: 'Accept Payment', confirm: 'Accept', sent: ['I', 'A'], status: 'Processing', order: 'acceptOrder' },
        { name: 'Deny Payment', confirm: 'Deny', sent: [], status: 'Canceled', order: 'denyOrder' },
    ] as const) {
        test(`${review.name} settles an order held for review`, async ({ page }) => {
            await openOrder(page, invoices[review.order]);

            await runAction(page, review.name, review.confirm, {
                method: 'GET',
                route: /order\/reviewPayment\//,
                back: /order\/view\//,
            });

            expect(gateway.calls.map((call) => call.fields.get('TRXTYPE'))).toEqual(review.sent);
            await openOrder(page, invoices[review.order]);
            await expect(action(page, 'Accept Payment')).toHaveCount(0);
            await expect(action(page, 'Deny Payment')).toHaveCount(0);
            await expect(page.locator('.nebula-order-view').getByText(review.status, { exact: true }).first()).toBeVisible();
        });
    }

    test('Cancel ends a billing agreement at PayPal and in the shop', async ({ page }) => {
        const view = `paypal/billing_agreement/view/agreement/${invoices.agreement}/`;
        await page.goto(adminUrl(view), { waitUntil: 'domcontentloaded' });

        await runAction(page, 'Cancel', 'Cancel Agreement', {
            method: 'GET',
            route: /billing_agreement\/cancel\//,
            back: /billing_agreement\/view\//,
        });

        expect(gateway.calls.map((call) => [
            call.fields.get('METHOD'),
            call.fields.get('REFERENCEID'),
            call.fields.get('BILLINGAGREEMENTSTATUS'),
        ])).toEqual([['BillAgreementUpdate', invoices.agreementReference, 'Canceled']]);
        await page.goto(adminUrl(view), { waitUntil: 'domcontentloaded' });
        await expect(action(page, 'Cancel'), 'a canceled agreement cannot be canceled again').toHaveCount(0);
    });
});
