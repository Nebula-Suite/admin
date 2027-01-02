import { test, expect, type Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import path from 'path';
import { adminUrl } from '../support/env';

/**
 * The buttons on Design Configuration and Currency Rates (admin#26). Each value is read back from a
 * fresh page and then put back to what it was.
 */

const DESIGN = 'theme/design_config/edit/scope/default/';
const RATES = 'admin/system_currency/index/';
const CURRENCY_FIXTURE = path.resolve(__dirname, '../fixtures/second-currency.php');

/**
 * Runs the second currency fixture.
 *
 * @param {string[]} args The mode and its argument.
 * @returns {string} What the fixture printed.
 */
function currencyFixture(...args: string[]): string {
    return execFileSync('php', [CURRENCY_FIXTURE, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
}

/**
 * Clicks a button and waits for its save to answer and the next page to load.
 *
 * @param {Page} page The admin page.
 * @param {string} name The button.
 * @param {string} route Part of the save address.
 * @returns {Promise<void>}
 */
async function save(page: Page, name: string, route: string): Promise<void> {
    const [response] = await Promise.all([
        page.waitForResponse((candidate) => candidate.url().includes(route)),
        page.getByRole('button', { name, exact: true }).first().click(),
    ]);
    expect(response.request().method()).toBe('POST');
    expect(response.status(), 'the save redirects').toBe(302);
    await page.waitForLoadState('domcontentloaded');
}

test.describe('Design configuration', () => {
    test.describe.configure({ mode: 'serial' });

    /**
     * Opens the default scope with the HTML Head section unfolded.
     *
     * @param {Page} page The admin page.
     * @returns {Promise<import('@playwright/test').Locator>} The page title prefix field.
     */
    async function openPrefix(page: Page) {
        await page.goto(adminUrl(DESIGN), { waitUntil: 'domcontentloaded' });
        const prefix = page.locator('#nebula-field-head_title_prefix');
        if (!await prefix.isVisible()) {
            await page.locator('summary', { hasText: 'HTML Head' }).click();
        }
        return prefix;
    }

    test('Save & Continue saves and stays, Save saves and returns to the list', async ({ page }) => {
        const value = `Pw ${Date.now()}`;
        let prefix = await openPrefix(page);
        const original = await prefix.inputValue();

        await prefix.fill(value);
        await save(page, 'Save & Continue', '/design_config/save/');
        await expect(page).toHaveURL(/design_config\/edit\//);
        prefix = await openPrefix(page);
        await expect(prefix).toHaveValue(value);

        await prefix.fill(original);
        await save(page, 'Save', '/design_config/save/');
        await expect(page).toHaveURL(/design_config\/(index\/|key\/|$)/);
        prefix = await openPrefix(page);
        await expect(prefix).toHaveValue(original);
    });

    test('Reset to Default puts the default robots.txt text back in the field', async ({ page }) => {
        await page.goto(adminUrl(DESIGN), { waitUntil: 'domcontentloaded' });
        const robots = page.locator('#nebula-field-custom_instructions');
        if (!await robots.isVisible()) {
            await page.locator('summary', { hasText: 'Search Engine Robots' }).click();
        }
        await robots.fill('Playwright');
        await page.getByRole('button', { name: 'Reset to Default', exact: true }).click();
        await expect(robots).toHaveValue(/User-agent: \*/);
        await expect(robots).not.toHaveValue(/Playwright/);
    });
});

test.describe('Currency Rates', () => {
    let replaced = '';

    test.beforeAll(() => {
        replaced = currencyFixture('setup');
    });

    test.afterAll(() => {
        if (replaced) {
            currencyFixture('teardown', replaced);
        }
    });

    test('Reset drops what was typed, Save Currency Rates saves it', async ({ page }) => {
        await page.goto(adminUrl(RATES), { waitUntil: 'domcontentloaded' });
        const rate = page.locator('#rate-form input[type="text"]:not([disabled])').first();
        const original = await rate.inputValue();

        await rate.fill('7.7777');
        await Promise.all([
            page.waitForEvent('domcontentloaded'),
            page.getByRole('button', { name: 'Reset', exact: true }).click(),
        ]);
        await expect(rate).toHaveValue(original);

        await rate.fill('7.7777');
        await save(page, 'Save Currency Rates', '/system_currency/saveRates/');
        await page.goto(adminUrl(RATES), { waitUntil: 'domcontentloaded' });
        await expect(rate).toHaveValue(/^7\.7777/);

        await rate.fill(original);
        await save(page, 'Save Currency Rates', '/system_currency/saveRates/');
        await page.goto(adminUrl(RATES), { waitUntil: 'domcontentloaded' });
        await expect(rate).toHaveValue(original);
    });
});
