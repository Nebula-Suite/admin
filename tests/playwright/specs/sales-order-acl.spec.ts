import { test, expect, Browser, Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import { randomBytes } from 'crypto';
import path from 'path';
import { adminUrl, env } from '../support/env';
import { completeTwoStepIfChallenged } from '../support/totp';
import { ownUrl } from '../support/journey';

/**
 * Order view header buttons follow the role (admin#56). Invoice, Ship, Credit Memo, Cancel, Hold and
 * Unhold used to show on the order state alone, so a role without the right saw a button that led
 * to "Sorry, you need permissions". A role that may only view and ship must see Ship and none of the
 * others. Edit (admin#36) also needs an order core lets you edit, so an order on hold has none,
 * and the create right, because New Order does the editing.
 *
 * Every absence is paired with a presence: the shared admin must see the same button on the same
 * order first, otherwise "not there" could mean the order never offered it. Each restricted user
 * signs in on its own context and account, so the shared admin session other specs reuse is never
 * signed out (Magento ends a user's other sessions when that user signs in again).
 */

const FIXTURE = path.resolve(__dirname, '../fixtures/order-acl.php');
const SHIP_USER = 'pw_order_acl';
const EDIT_USER = 'pw_order_acl_edit';
const PASSWORD = `Acl-${randomBytes(6).toString('hex')}-Aa1!`;
const TOTP_SECRET = Array.from(randomBytes(32), (byte) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[byte % 32]).join('');

type Orders = { open: number; held: number; paid: number };

/**
 * Runs the order ACL fixture and returns its last output line.
 *
 * @param {string[]} args The fixture mode and its arguments.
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
 * Opens a page signed in as a restricted user, on a context of its own.
 *
 * @param {Browser} browser
 * @param {string} username
 * @returns {Promise<Page>}
 */
async function restrictedPage(browser: Browser, username: string): Promise<Page> {
    const context = await browser.newContext({ storageState: { cookies: [], origins: [] }, ignoreHTTPSErrors: true });
    const page = await context.newPage();
    await page.goto(env.adminUrl, { waitUntil: 'domcontentloaded' });
    await page.fill('#username', username);
    await page.fill('#login', PASSWORD);
    await page.locator('button.action-login, button[type="submit"]').first().click();
    await completeTwoStepIfChallenged(page, TOTP_SECRET);
    await expect(page.locator('#username'), 'the restricted user could not sign in').toBeHidden({ timeout: 15_000 });

    return page;
}

const buttons = {
    invoice: (page: Page) => page.getByRole('link', { name: 'Invoice', exact: true }),
    ship: (page: Page) => page.getByRole('link', { name: 'Ship', exact: true }),
    creditMemo: (page: Page) => page.getByRole('link', { name: 'Credit Memo', exact: true }),
    edit: (page: Page) => page.getByRole('button', { name: 'Edit', exact: true }),
    cancel: (page: Page) => page.getByRole('button', { name: 'Cancel', exact: true }),
    hold: (page: Page) => page.getByRole('button', { name: 'Hold', exact: true }),
    unhold: (page: Page) => page.getByRole('button', { name: 'Unhold', exact: true }),
};

test.describe('Order view actions follow the role', () => {
    test.describe.configure({ mode: 'serial' });

    let snapshot = '';
    let orders: Orders;

    test.beforeAll(() => {
        snapshot = runFixture(['setup']);
        orders = JSON.parse(snapshot) as Orders;
    });

    test.afterAll(() => {
        if (snapshot !== '') {
            runFixture(['teardown', snapshot]);
        }
    });

    test('the shared admin is offered every action the orders allow', async ({ page }) => {
        await page.goto(adminUrl(`sales/order/view/order_id/${orders.open}/`), { waitUntil: 'domcontentloaded' });
        for (const name of ['edit', 'invoice', 'ship', 'cancel', 'hold'] as const) {
            await expect(buttons[name](page), `${name} on the open order`).toBeVisible();
        }

        await page.goto(adminUrl(`sales/order/view/order_id/${orders.held}/`), { waitUntil: 'domcontentloaded' });
        await expect(buttons.unhold(page)).toBeVisible();
        await expect(buttons.edit(page), 'Edit shown on an order on hold').toHaveCount(0);

        await page.goto(adminUrl(`sales/order/view/order_id/${orders.paid}/`), { waitUntil: 'domcontentloaded' });
        await expect(buttons.creditMemo(page)).toBeVisible();
    });

    test('Edit warns first and then opens the order in New Order, by keyboard', async ({ page }) => {
        const view = adminUrl(`sales/order/view/order_id/${orders.open}/`);
        await page.goto(view, { waitUntil: 'domcontentloaded' });
        const dialog = page.getByRole('dialog');

        await buttons.edit(page).press('Enter');
        await expect(dialog).toContainText('Are you sure? This order will be canceled and a new one will be created instead.');
        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();
        expect(page.url()).toContain('sales/order/view');
        await expect(buttons.edit(page), 'focus goes back to Edit').toBeFocused();

        await buttons.edit(page).press('Enter');
        await dialog.getByRole('button', { name: 'Ok', exact: true }).press('Enter');
        await page.waitForURL(/sales\/order_edit\/(?!start)/);
        await expect(page.getByText(/^Edit Order #/)).toBeVisible();
        await expect(page.locator('[name="order[billing_address][lastname]"]')).not.toHaveValue('');

        await page.goto(await ownUrl(page, 'sales/order_create/start/'), { waitUntil: 'domcontentloaded' });
        await expect(page.getByText(/^Edit Order #/), 'the shared session is still editing an order').toHaveCount(0);

        await page.goto(view, { waitUntil: 'domcontentloaded' });
        await expect(buttons.edit(page), 'the order stays as it was until the new one is submitted').toBeVisible();
    });

    test('Validate VAT Number on the order address page asks core and prints the answer', async ({ page }) => {
        const requests: URLSearchParams[] = [];
        await page.route('**/system_config_validatevat/validateAdvanced/**', async (route) => {
            const params = new URLSearchParams(route.request().postData() ?? '');
            requests.push(params);
            const valid = params.get('vat') === 'NL123456789B01';
            await route.fulfill({ json: { valid, group: null, success: true } });
        });

        await page.goto(adminUrl(`sales/order/view/order_id/${orders.open}/`), { waitUntil: 'domcontentloaded' });
        await page.getByRole('link', { name: 'Edit', exact: true }).first().click();
        await page.waitForURL(/sales\/order\/address/);

        const number = page.locator('[name="vat_id"]');
        const validate = page.getByRole('button', { name: 'Validate VAT Number' });
        const answer = page.locator('.nebula-inline-result');
        await page.locator('[name="country_id"]').selectOption('BE');
        await number.fill('');
        await expect(validate, 'nothing to check without a number').toBeDisabled();

        await number.fill('BE000');
        await validate.press('Enter');
        await expect(answer).toHaveText('The VAT ID entered (BE000) is not a valid VAT ID.');
        await number.fill('BE0001');
        await expect(answer, 'the answer was for another number').toBeHidden();

        await page.locator('[name="country_id"]').selectOption('NL');
        await number.fill('NL123456789B01');
        await validate.press('Enter');
        await expect(answer).toHaveText('The VAT ID is valid.');
        await page.locator('[name="country_id"]').selectOption('BE');
        await expect(answer, 'the answer was for another country').toBeHidden();

        expect(requests.map((params) => params.get('country'))).toEqual(['BE', 'NL']);
        expect(requests[1].get('form_key')).toBeTruthy();
        expect(Number(requests[1].get('store_id')), 'the store of the order').toBeGreaterThan(0);
    });

    test('a role that may only view and ship sees Ship and no other action', async ({ browser }) => {
        const page = await restrictedPage(browser, SHIP_USER);
        try {
            await page.goto(await ownUrl(page, `sales/order/view/order_id/${orders.open}/`), { waitUntil: 'domcontentloaded' });
            await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
            await expect(buttons.ship(page)).toBeVisible();
            for (const name of ['edit', 'invoice', 'cancel', 'hold'] as const) {
                await expect(buttons[name](page), `${name} shown to a role without its right`).toHaveCount(0);
            }

            await page.goto(await ownUrl(page, `sales/order/view/order_id/${orders.held}/`), { waitUntil: 'domcontentloaded' });
            await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
            await expect(buttons.unhold(page), 'Unhold shown to a role without its right').toHaveCount(0);

            await page.goto(await ownUrl(page, `sales/order/view/order_id/${orders.paid}/`), { waitUntil: 'domcontentloaded' });
            await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
            await expect(buttons.creditMemo(page), 'Credit Memo shown to a role without its right').toHaveCount(0);
        } finally {
            await page.context().close();
        }
    });

    test('a role that may edit but not create orders is offered no Edit', async ({ browser }) => {
        const page = await restrictedPage(browser, EDIT_USER);
        try {
            await page.goto(await ownUrl(page, `sales/order/view/order_id/${orders.open}/`), { waitUntil: 'domcontentloaded' });
            await expect(page.getByRole('link', { name: 'Edit', exact: true }).first(), 'the role holds the edit right').toBeVisible();
            await expect(buttons.edit(page), 'Edit shown to a role that cannot use New Order').toHaveCount(0);
        } finally {
            await page.context().close();
        }
    });
});
