import { test, expect, type Browser, type Locator, type Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import { randomBytes } from 'crypto';
import path from 'path';
import { adminUrl, env } from '../support/env';
import { completeTwoStepIfChallenged } from '../support/totp';
import { ownUrl } from '../support/journey';

/**
 * Cancel, hold and unhold on the order list (admin#26). Core changes the orders. Every test reads
 * the state of each order afterwards, because the message alone would not show a wrong selection.
 */

const FIXTURE = path.resolve(__dirname, '../fixtures/sales-bulk-actions.php');
const USERNAME = 'pw_sales_bulk';
const PASSWORD = `Acl-${randomBytes(6).toString('hex')}-Aa1!`;
const TOTP_SECRET = Array.from(randomBytes(32), (byte) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[byte % 32]).join('');

interface Orders {
    open: [number, number, number];
    complete: number;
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
 * Presses a bulk action from the keyboard and returns the dialog it opens.
 *
 * @param {Page} page The order list with rows selected.
 * @param {string} name The action's label.
 * @returns {Promise<Locator>}
 */
async function asked(page: Page, name: string): Promise<Locator> {
    await page.getByRole('button', { name, exact: true }).press('Enter');
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();

    return dialog;
}

/**
 * Confirms the dialog from the keyboard and waits for the list to return.
 *
 * @param {Page} page The order list.
 * @param {Locator} dialog The open dialog.
 * @returns {Promise<void>}
 */
async function confirmed(page: Page, dialog: Locator): Promise<void> {
    const answer = page.waitForEvent('load');
    await dialog.getByRole('button', { name: 'Confirm', exact: true }).press('Enter');
    await answer;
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

test.describe('Bulk actions on orders', () => {
    test.describe.configure({ mode: 'serial' });

    let snapshot = '';
    let orders: Orders;

    /** @returns {string[]} The states of the three open orders and the complete one, in that order. */
    const states = (): string[] => {
        const byId = JSON.parse(runFixture(['status', snapshot])) as Record<string, string>;

        return [...orders.open, orders.complete].map((id) => byId[id] ?? 'missing');
    };

    test.beforeAll(() => {
        snapshot = runFixture(['setup']);
        orders = JSON.parse(snapshot) as Orders;
    });

    test.afterAll(() => {
        if (snapshot !== '') {
            runFixture(['teardown', snapshot]);
        }
    });

    test.beforeEach(async ({ page }) => {
        await page.goto(adminUrl('sales/order/'), { waitUntil: 'domcontentloaded' });
    });

    test('closing the dialog changes nothing', async ({ page }) => {
        await selectRows(page, [orders.open[0]]);
        const dialog = await asked(page, 'Cancel Orders');
        await expect(dialog.getByRole('button')).toHaveText(['Keep orders', 'Confirm']);
        await dialog.getByRole('button', { name: 'Keep orders' }).press('Enter');

        await expect(dialog).toBeHidden();
        await expect(page.getByText('1 selected')).toBeVisible();
        expect(states()).toEqual(['new', 'new', 'new', 'complete']);
    });

    test('after select all the dialog says how many orders', async ({ page }) => {
        await page.goto(adminUrl('sales/order/index/pageSize/2/'), { waitUntil: 'domcontentloaded' });
        const boxes = page.locator('tbody input[type="checkbox"][value]');
        await expect(boxes).toHaveCount(2);
        for (const box of await boxes.all()) {
            await box.check();
        }
        const selectAll = page.getByRole('button', { name: /^Select all \d+$/ });
        const total = (await selectAll.innerText()).match(/\d+/)?.[0] ?? '';
        await selectAll.press('Enter');

        const dialog = await asked(page, 'Cancel Orders');
        await expect(dialog.getByText(`${total} selected`, { exact: true })).toBeVisible();
        await dialog.getByRole('button', { name: 'Keep orders' }).press('Enter');
        expect(states()).toEqual(['new', 'new', 'new', 'complete']);
    });

    test('hold changes the orders that allow it and counts the rest', async ({ page }) => {
        await selectRows(page, [orders.open[0], orders.open[1], orders.complete]);
        const dialog = await asked(page, 'Hold Orders');
        await expect(dialog.getByRole('button')).toHaveText(['Cancel', 'Confirm']);
        await confirmed(page, dialog);

        const notices = page.getByLabel('Notifications');
        await expect(notices.getByText('You have put 2 order(s) on hold.')).toBeVisible();
        await expect(notices.getByText('1 order(s) were not put on hold.')).toBeVisible();
        expect(states()).toEqual(['holded', 'holded', 'new', 'complete']);
    });

    test('unhold releases them and counts the rest', async ({ page }) => {
        await selectRows(page, [...orders.open]);
        await confirmed(page, await asked(page, 'Unhold Orders'));

        const notices = page.getByLabel('Notifications');
        await expect(notices.getByText('2 order(s) have been released from on hold status.')).toBeVisible();
        await expect(notices.getByText('1 order(s) were not released from on hold status.')).toBeVisible();
        expect(states()).toEqual(['new', 'new', 'new', 'complete']);
    });

    test('cancel leaves the orders that are not ticked alone', async ({ page }) => {
        await selectRows(page, [orders.open[0], orders.complete]);
        await confirmed(page, await asked(page, 'Cancel Orders'));

        const notices = page.getByLabel('Notifications');
        await expect(notices.getByText('We canceled 1 order(s).')).toBeVisible();
        await expect(notices.getByText('1 order(s) cannot be canceled.')).toBeVisible();
        expect(states()).toEqual(['canceled', 'new', 'new', 'complete']);
    });

    test('a role that may only hold is offered Hold and nothing else', async ({ browser }) => {
        const page = await restrictedPage(browser);
        try {
            await page.goto(await ownUrl(page, 'sales/order/'), { waitUntil: 'domcontentloaded' });
            await selectRows(page, [orders.open[1]]);
            await expect(page.getByRole('button', { name: /^(Cancel|Hold|Unhold) Orders$/ })).toHaveText(['Hold Orders']);
            await confirmed(page, await asked(page, 'Hold Orders'));
            expect(states()).toEqual(['canceled', 'holded', 'new', 'complete']);
        } finally {
            await page.context().close();
        }
    });
});
