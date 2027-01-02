import { test, expect, Browser, Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import { randomBytes } from 'crypto';
import path from 'path';
import { adminUrl, env } from '../support/env';
import { completeTwoStepIfChallenged } from '../support/totp';
import { ownUrl } from '../support/journey';

/**
 * Submit Comment on the order view. The form was a plain submit without `history[status]`, so core
 * answered with an error as JSON and saved nothing. Core answers with a fragment or JSON either way,
 * so the form submits in the background and the page stays.
 *
 * The status list beside it offers what core's does: the statuses of the order's state.
 */

const FIXTURE = path.resolve(__dirname, '../fixtures/order-acl.php');
const COMMENTS = path.resolve(__dirname, '../fixtures/order-comments.php');
const SHIP_USER = 'pw_order_acl';
const PASSWORD = `Acl-${randomBytes(6).toString('hex')}-Aa1!`;
const TOTP_SECRET = Array.from(randomBytes(32), (byte) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[byte % 32]).join('');
const MARKER = `pw-comment-${randomBytes(4).toString('hex')}`;

type Comment = { comment: string; is_customer_notified: string | null; is_visible_on_front: string };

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

/**
 * The comments this run has saved.
 *
 * @returns {Comment[]}
 */
function savedComments(): Comment[] {
    const out = execFileSync('php', [COMMENTS, 'read', MARKER], { encoding: 'utf8' });

    return JSON.parse(out.trim().split('\n').pop() ?? '[]') as Comment[];
}

const field = (page: Page) => page.getByRole('textbox', { name: 'Comment', exact: true });
const submit = (page: Page) => page.getByRole('button', { name: 'Submit Comment' });
const history = (page: Page) => page.locator('[data-order-history]');
const statusList = (page: Page) => page.getByRole('combobox', { name: 'Status', exact: true });
const statusChip = (page: Page) => page.locator('[data-order-status]');

test.describe('Order comments', () => {
    test.describe.configure({ mode: 'serial' });

    let snapshot = '';
    let view = '';
    let orderId = 0;

    test.beforeAll(() => {
        snapshot = runFixture(['setup']);
        orderId = (JSON.parse(snapshot) as { open: number }).open;
        view = `sales/order/view/order_id/${orderId}/`;
    });

    test.afterAll(() => {
        execFileSync('php', [COMMENTS, 'remove', MARKER]);
        if (snapshot !== '') {
            runFixture(['teardown', snapshot]);
        }
    });

    test('Submit Comment saves the comment and shows it without leaving the order', async ({ page }) => {
        await page.goto(adminUrl(view), { waitUntil: 'domcontentloaded' });
        const url = page.url();

        await field(page).fill(`${MARKER} first`);
        await page.getByRole('checkbox', { name: 'Visible on Storefront' }).check();
        await submit(page).click();

        await expect(page.getByRole('status').filter({ hasText: 'Your comment was added.' })).toBeVisible();
        await expect(history(page)).toContainText(`${MARKER} first`);
        await expect(field(page)).toHaveValue('');
        expect(page.url()).toBe(url);
        expect(savedComments()).toHaveLength(1);
        expect(Number(savedComments()[0].is_visible_on_front)).toBe(1);
        expect(Number(savedComments()[0].is_customer_notified)).toBe(0);

        await field(page).fill(`${MARKER} second`);
        await page.getByRole('checkbox', { name: 'Notify Customer' }).check();
        await submit(page).press('Enter');
        await expect(history(page)).toContainText(`${MARKER} second`);
        expect(Number(savedComments()[1].is_customer_notified)).toBe(1);
        expect(Number(savedComments()[1].is_visible_on_front)).toBe(0);
    });

    test('a status is saved with a comment or alone, and a later comment keeps it', async ({ page }) => {
        execFileSync('php', [COMMENTS, 'add-status', MARKER]);
        await page.goto(adminUrl(view), { waitUntil: 'domcontentloaded' });
        const initial = await statusList(page).inputValue();
        await expect(statusList(page).locator(`option[value="${MARKER}"]`)).toHaveCount(1);
        await expect(statusList(page).locator('option[value="complete"]'), 'another state').toHaveCount(0);

        await statusList(page).selectOption(MARKER);
        await submit(page).click();
        await expect(page.getByRole('status').filter({ hasText: 'The order status was updated.' })).toBeVisible();
        await expect(statusChip(page)).toHaveText(MARKER);
        await expect(statusList(page)).toHaveValue(MARKER);

        await field(page).fill(`${MARKER} kept`);
        await submit(page).click();
        await expect(history(page)).toContainText(`${MARKER} kept`);
        await expect(statusChip(page)).toHaveText(MARKER);

        await statusList(page).selectOption(initial);
        await field(page).fill(`${MARKER} back`);
        await submit(page).click();
        await expect(history(page)).toContainText(`${MARKER} back`);
        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect(statusList(page)).toHaveValue(initial);
    });

    test('a comment that cannot be saved says why on the order page', async ({ page }) => {
        await page.goto(adminUrl(view), { waitUntil: 'domcontentloaded' });
        const alert = page.getByRole('alert').filter({ hasText: /\S/ });
        const before = savedComments().length;

        await submit(page).click();
        await expect(alert).toContainText('Please provide a comment text');

        await page.route('**/sales/order/addComment/**', (route) => route.fulfill({ status: 500, body: '' }));
        await field(page).fill(`${MARKER} lost`);
        await submit(page).click();
        await expect(alert).toHaveText('The comment could not be saved. Reload the page and try again.');
        await expect(field(page), 'the text is kept').toHaveValue(`${MARKER} lost`);
        expect(savedComments()).toHaveLength(before);
    });

    test('a role without the comment right gets no form and is refused', async ({ browser }) => {
        const page = await restrictedPage(browser, SHIP_USER);
        try {
            await page.goto(await ownUrl(page, view), { waitUntil: 'domcontentloaded' });
            await expect(history(page)).toContainText(`${MARKER} first`);
            await expect(field(page)).toHaveCount(0);
            await expect(submit(page)).toHaveCount(0);

            const status = await page.evaluate(
                async ({ url, comment }) => {
                    const body = new FormData();
                    body.append('form_key', (window as unknown as { FORM_KEY: string }).FORM_KEY);
                    body.append('history[comment]', comment);
                    body.append('history[status]', 'pending');
                    const response = await fetch(url, {
                        method: 'POST',
                        body,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    });

                    return response.status;
                },
                { url: await ownUrl(page, `sales/order/addComment/order_id/${orderId}/`), comment: `${MARKER} denied` },
            );

            expect(status).toBe(403);
            expect(savedComments().map((row) => row.comment)).not.toContain(`${MARKER} denied`);
        } finally {
            await page.context().close();
        }
    });
});
