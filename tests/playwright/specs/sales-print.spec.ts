import { test, expect, type Browser, type Download, type Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import { randomBytes } from 'crypto';
import { readFileSync } from 'fs';
import path from 'path';
import { adminUrl, env } from '../support/env';
import { completeTwoStepIfChallenged } from '../support/totp';
import { ownUrl } from '../support/journey';

/**
 * Print on the invoice, shipment and credit memo pages and the print actions of the four sales
 * lists (admin#36). Core makes the PDF. The pages in each file are counted, so an action that
 * prints the wrong documents fails, not only one that prints nothing.
 */

const FIXTURE = path.resolve(__dirname, '../fixtures/sales-print.php');
const USERNAME = 'pw_sales_print';
const PASSWORD = `Acl-${randomBytes(6).toString('hex')}-Aa1!`;
const TOTP_SECRET = Array.from(randomBytes(32), (byte) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[byte % 32]).join('');

interface Documents {
    full: number;
    bare: number;
    invoice: number;
    labelShipment: number;
    plainShipment: number;
    creditmemo: number;
    fullNumber: string;
}

/**
 * Runs the fixture and returns its last output line.
 *
 * @param {string[]} args The fixture mode and its argument.
 * @returns {string}
 */
function runFixture(args: string[]): string {
    const out = execFileSync('php', [FIXTURE, ...args], {
        encoding: 'utf8',
        env: { ...process.env, NEBULA_ACL_PASSWORD: PASSWORD, NEBULA_ACL_TOTP_SECRET: TOTP_SECRET },
        stdio: ['ignore', 'pipe', 'pipe'],
    });

    return out.trim().split('\n').pop() ?? '';
}

/**
 * Ticks these rows of the open list.
 *
 * @param {Page} page The list page.
 * @param {number[]} ids The records to select.
 * @returns {Promise<void>}
 */
async function selectRows(page: Page, ids: number[]): Promise<void> {
    for (const id of ids) {
        await page.locator(`tbody input[type="checkbox"][value="${id}"]`).check();
    }
}

/**
 * Counts the pages of a downloaded PDF.
 *
 * @param {Download} download The finished download.
 * @returns {Promise<number>}
 */
async function pdfPages(download: Download): Promise<number> {
    const content = readFileSync(await download.path(), 'latin1');
    expect(content.startsWith('%PDF'), download.suggestedFilename()).toBe(true);

    return content.match(/\/Type\s*\/Page\b/g)?.length ?? 0;
}

/**
 * Runs a print action from the keyboard and returns the page count of its PDF.
 *
 * @param {Page} page The list or document page.
 * @param {'button' | 'link'} role The control's role.
 * @param {string} name The control's label.
 * @returns {Promise<number>}
 */
async function printed(page: Page, role: 'button' | 'link', name: string): Promise<number> {
    const download = page.waitForEvent('download');
    await page.getByRole(role, { name, exact: true }).press('Enter');
    await expect(page.getByRole('dialog'), 'printing asks nothing').toHaveCount(0);

    return pdfPages(await download);
}

/**
 * Opens a page signed in as the restricted user, on a context of its own.
 *
 * @param {Browser} browser The test's browser.
 * @returns {Promise<Page>}
 */
async function restrictedPage(browser: Browser): Promise<Page> {
    const context = await browser.newContext({ storageState: { cookies: [], origins: [] }, ignoreHTTPSErrors: true });
    const page = await context.newPage();
    await page.goto(env.adminUrl, { waitUntil: 'domcontentloaded' });
    await page.fill('#username', USERNAME);
    await page.fill('#login', PASSWORD);
    await page.locator('button.action-login, button[type="submit"]').first().click();
    await completeTwoStepIfChallenged(page, TOTP_SECRET);
    await expect(page.locator('#username'), 'the restricted user could not sign in').toBeHidden({ timeout: 15_000 });

    return page;
}

test.describe('Printing sales documents', () => {
    test.describe.configure({ mode: 'serial' });

    let snapshot = '';
    let documents: Documents;

    test.beforeAll(() => {
        snapshot = runFixture(['setup']);
        documents = JSON.parse(snapshot) as Documents;
    });

    test.afterAll(() => {
        if (snapshot !== '') {
            runFixture(['teardown', snapshot]);
        }
    });

    test('each document page prints its own document', async ({ page }) => {
        for (const route of [
            `sales/invoice/view/invoice_id/${documents.invoice}/`,
            `sales/shipment/view/shipment_id/${documents.labelShipment}/`,
            `sales/creditmemo/view/creditmemo_id/${documents.creditmemo}/`,
        ]) {
            await page.goto(adminUrl(route), { waitUntil: 'domcontentloaded' });
            expect(await printed(page, 'link', 'Print'), route).toBe(1);
        }
    });

    test('the order list prints every kind of document and stays usable', async ({ page }) => {
        await page.goto(adminUrl('sales/order/'), { waitUntil: 'domcontentloaded' });
        await selectRows(page, [documents.full, documents.bare]);

        for (const [name, pages] of [
            ['Print Invoices', 1],
            ['Print Packing Slips', 1],
            ['Print Credit Memos', 1],
            ['Print All', 3],
            ['Print Shipping Labels', 1],
        ] as const) {
            expect(await printed(page, 'button', name), name).toBe(pages);
        }
        await expect(page.getByText('2 selected')).toBeVisible();
    });

    test('an order without documents gives the message of core', async ({ page }) => {
        for (const [name, message] of [
            ['Print Invoices', 'There are no printable documents related to selected orders.'],
            ['Print Shipping Labels', 'There are no shipping labels related to selected orders.'],
        ]) {
            await page.goto(adminUrl('sales/order/'), { waitUntil: 'domcontentloaded' });
            await selectRows(page, [documents.bare]);
            await page.getByRole('button', { name, exact: true }).click();

            await expect(page.getByLabel('Notifications').getByText(message)).toBeVisible();
            await selectRows(page, [documents.bare]);
        }
    });

    test('a filtered order list prints only the selected rows', async ({ page }) => {
        await page.goto(
            `${adminUrl('sales/order/')}?filters[increment_id]=${documents.fullNumber}`,
            { waitUntil: 'domcontentloaded' },
        );
        await expect(page.locator('tbody input[type="checkbox"]')).toHaveCount(1);
        await selectRows(page, [documents.full]);

        await expect(page.getByRole('button', { name: /^Select all/ })).toHaveCount(0);
        expect(await printed(page, 'button', 'Print Invoices')).toBe(1);
    });

    test('the document lists print what is selected', async ({ page }) => {
        for (const [route, ids, name, pages] of [
            ['sales/invoice/', [documents.invoice], 'Print Invoices', 1],
            ['sales/shipment/', [documents.labelShipment, documents.plainShipment], 'Print Packing Slips', 2],
            ['sales/shipment/', [documents.labelShipment, documents.plainShipment], 'Print Shipping Labels', 1],
            ['sales/creditmemo/', [documents.creditmemo], 'Print Credit Memos', 1],
        ] as const) {
            await page.goto(adminUrl(route), { waitUntil: 'domcontentloaded' });
            await selectRows(page, [...ids]);
            expect(await printed(page, 'button', name), `${route} ${name}`).toBe(pages);
        }
    });

    test('a role that may only ship is offered packing slips and nothing else', async ({ browser }) => {
        const page = await restrictedPage(browser);
        try {
            await page.goto(await ownUrl(page, 'sales/order/'), { waitUntil: 'domcontentloaded' });
            await selectRows(page, [documents.full]);
            await expect(page.getByRole('button', { name: /^Print/ })).toHaveText(['Print Packing Slips']);
            expect(await printed(page, 'button', 'Print Packing Slips')).toBe(1);

            for (const route of ['sales/invoice/', 'sales/shipment/', 'sales/creditmemo/']) {
                await page.goto(await ownUrl(page, route), { waitUntil: 'domcontentloaded' });
                await expect(page.locator('.nebula-grid'), `${route} opened without its right`).toHaveCount(0);
            }
        } finally {
            await page.context().close();
        }
    });
});
