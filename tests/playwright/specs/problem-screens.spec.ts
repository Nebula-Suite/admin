import { test, expect, type Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import path from 'path';
import { adminUrl, env } from '../support/env';

/**
 * The buttons on the two screens that list what went wrong (admin#26): Retry on a bulk action, and
 * Unsubscribe and Delete on the newsletter problems. The result is read from the database or from
 * a fresh page, never from the success message.
 */

const FIXTURE = path.resolve(__dirname, '../fixtures/problem-rows.php');

/**
 * Runs the problem rows fixture.
 *
 * @param {string[]} args The mode and its argument.
 * @returns {string} What the fixture printed.
 */
function fixture(...args: string[]): string {
    return execFileSync('php', [FIXTURE, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
}

test.describe('Bulk action details', () => {
    let uuid = '';

    test.beforeAll(() => {
        uuid = fixture('bulk-setup', env.adminUser);
    });

    test.afterAll(() => {
        if (uuid) {
            fixture('bulk-teardown', uuid);
        }
    });

    test('Retry puts the selected failed operations back in the queue', async ({ page }) => {
        await page.goto(adminUrl(`bulk/bulk/details/uuid/${uuid}/`), { waitUntil: 'domcontentloaded' });
        await page.getByRole('checkbox', { name: 'Nebula Playwright lock timeout' }).check();
        expect(fixture('bulk-open', uuid)).toBe('0');

        const [response] = await Promise.all([
            page.waitForResponse((candidate) => candidate.url().includes('/bulk/bulk/retry/')),
            page.waitForURL(/\/bulk\/index/, { waitUntil: 'domcontentloaded' }),
            page.getByRole('button', { name: 'Retry', exact: true }).click(),
        ]);
        expect(response.request().method()).toBe('POST');
        expect(fixture('bulk-open', uuid)).toBe('2');
    });
});

test.describe('Newsletter problems', () => {
    const stamp = String(Date.now());

    test.beforeAll(() => {
        fixture('newsletter-setup', stamp);
    });

    test.afterAll(() => {
        fixture('newsletter-teardown', stamp);
    });

    /**
     * Opens the grid and ticks the row of one subscriber.
     *
     * @param {Page} page The admin page.
     * @param {string} email The subscriber.
     * @returns {Promise<void>}
     */
    async function select(page: Page, email: string): Promise<void> {
        await page.goto(adminUrl('newsletter/problem/index/'), { waitUntil: 'domcontentloaded' });
        await page.locator('tr', { hasText: email }).getByRole('checkbox').check();
    }

    test('Unsubscribe Selected unsubscribes the person', async ({ page }) => {
        const email = `pw-unsubscribe-${stamp}@example.invalid`;
        await select(page, email);
        await page.getByRole('button', { name: 'Unsubscribe Selected', exact: true }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Confirm', exact: true }).click();
        await expect.poll(() => fixture('newsletter-status', email)).toBe('3');
    });

    test('Delete Selected Problems removes the problem', async ({ page }) => {
        const email = `pw-delete-${stamp}@example.invalid`;
        await select(page, email);
        await page.getByRole('button', { name: 'Delete Selected Problems', exact: true }).click();
        await Promise.all([
            page.waitForResponse((candidate) => candidate.url().includes('/problem/massDelete/')),
            page.getByRole('dialog').getByRole('button', { name: 'Confirm', exact: true }).click(),
        ]);

        await page.goto(adminUrl('newsletter/problem/index/'), { waitUntil: 'domcontentloaded' });
        await expect(page.locator('table').first()).toBeVisible();
        await expect(page.getByText(email)).toHaveCount(0);
        expect(fixture('newsletter-status', email), 'the subscriber stays').toBe('1');
    });
});
