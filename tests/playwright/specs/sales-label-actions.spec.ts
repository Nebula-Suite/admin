import { test, expect, type Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import path from 'path';
import { adminUrl } from '../support/env';

/**
 * PayPal Authorize and the shipping label and package buttons of admin#36. The gateway and the
 * carrier are not reachable: the shipment's label is a placeholder, and no label is requested.
 */

const FIXTURE = path.resolve(__dirname, '../fixtures/sales-label.php');

interface Orders {
    paypalOrder: number;
    labelShipment: number;
    unshippedOrder: number;
    flatShipment: number;
}

/**
 * Runs the fixture and returns its output.
 *
 * @param {string[]} args The fixture mode and its arguments.
 * @returns {string}
 */
function runFixture(args: string[]): string {
    return execFileSync('php', [FIXTURE, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
}

/**
 * Collects uncaught errors and console errors from here on.
 *
 * @param {Page} page The page to watch.
 * @returns {string[]}
 */
function watchErrors(page: Page): string[] {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => message.type() === 'error' && errors.push(message.text()));

    return errors;
}

/**
 * Asserts core's Create Packages dialog took focus, then closes it from the keyboard.
 *
 * @param {Page} page The page the dialog was just opened on.
 * @returns {Promise<void>}
 */
async function expectUsableDialog(page: Page): Promise<void> {
    const dialog = page.locator('.modal-slide:has(#packaging_window)');
    await expect(dialog).toBeVisible();
    await expect.poll(() => dialog.evaluate((element) => element.contains(document.activeElement))).toBe(true);
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
}

test.describe('PayPal Authorize and shipment label buttons', () => {
    test.describe.configure({ mode: 'serial' });

    let snapshot = '';
    let orders: Orders;

    test.beforeAll(() => {
        snapshot = runFixture(['setup']).trim().split('\n').pop() ?? '';
        orders = JSON.parse(snapshot) as Orders;
    });

    test.afterAll(() => {
        if (snapshot) {
            runFixture(['teardown', snapshot]);
        }
    });

    test('Authorize reaches core after confirming', async ({ page }) => {
        await page.goto(adminUrl(`sales/order/view/order_id/${orders.paypalOrder}/`), { waitUntil: 'domcontentloaded' });

        await page.getByRole('button', { name: 'Authorize' }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Authorize' }).click();

        await expect(page.getByLabel('Notifications').getByText(/Payment Gateway is unreachable/)).toBeVisible();
    });

    test('a labelled shipment prints its label and shows its packages', async ({ page }) => {
        await page.goto(adminUrl(`sales/shipment/view/shipment_id/${orders.labelShipment}/`));

        const label = page.waitForEvent('download');
        await page.getByRole('link', { name: 'Print Shipping Label' }).click();
        expect((await label).suggestedFilename()).toContain('ShippingLabel');

        await page.getByRole('button', { name: 'Show Packages' }).click();
        const packages = page.getByRole('dialog', { name: 'Packages' });
        await expect(packages.getByText('Nebula Playwright Parcel')).toBeVisible();

        const slip = page.waitForEvent('download');
        await packages.getByRole('link', { name: 'Print' }).click();
        expect((await slip).suggestedFilename()).toContain('.pdf');
    });

    test('Create Shipping Label opens core dialog from the keyboard', async ({ page }) => {
        const errors = watchErrors(page);
        await page.goto(adminUrl(`sales/shipment/view/shipment_id/${orders.labelShipment}/`));
        await page.waitForFunction(() => 'packaging' in window);

        await page.getByRole('button', { name: 'Create Shipping Label...' }).press('Enter');
        await expectUsableDialog(page);

        expect(errors).toEqual([]);
    });

    test('New Shipment opens the same dialog on submit', async ({ page }) => {
        const errors = watchErrors(page);
        await page.goto(adminUrl(`admin/order_shipment/new/order_id/${orders.unshippedOrder}/`));
        await page.waitForFunction(() => 'packaging' in window);

        await page.getByRole('checkbox', { name: /Create Shipping Label/ }).check();
        await page.getByRole('button', { name: /Submit Shipment/ }).click();
        await expectUsableDialog(page);

        expect(errors).toEqual([]);
    });

    test('a shipment without labels loads no RequireJS', async ({ page }) => {
        const requireJs: string[] = [];
        page.on('request', (request) => /requirejs/.test(request.url()) && requireJs.push(request.url()));

        await page.goto(adminUrl(`sales/shipment/view/shipment_id/${orders.flatShipment}/`), { waitUntil: 'networkidle' });

        await expect(page.getByRole('link', { name: 'Back' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Create Shipping Label...' })).toHaveCount(0);
        expect(requireJs).toEqual([]);
    });
});
