import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * The Marketing buttons Nebula's layouts used to drop (admin#34).
 *
 * Core puts Apply Rules on the Catalog Price Rule grid, Save and Apply on the rule form and Preview
 * Template on the newsletter queue form. Nebula replaces those screens with its own grid and forms,
 * which never carried the buttons, so a saved price rule could not be applied from the admin.
 * Each test clicks the button and proves it acted.
 *
 * Needs the newsletter queue `fixtures/seed.php` creates.
 */

const QUEUE_SUBJECT = 'Nebula Playwright newsletter';
const RULE_PREFIX = 'Nebula Playwright rule';
const QUEUE_BODY = 'Seeded newsletter body for the preview test.';

/**
 * Fills the required fields of a new catalog price rule.
 *
 * @param {Page} page The admin page, on the new rule form.
 * @param {string} name The rule name.
 * @returns {Promise<void>}
 */
async function fillNewRule(page: Page, name: string): Promise<void> {
    await page.locator('#nebula-field-name').fill(name);
    await page.getByLabel('Main Website').check();
    await page.getByLabel('General', { exact: true }).check();
    await page.locator('#nebula-field-simple_action').selectOption('by_percent');
    await page.locator('#nebula-field-discount_amount').fill('10');
}

/**
 * Deletes every price rule the Save and Apply test created, also after a failed assertion.
 *
 * @param {Page} page The admin page.
 * @returns {Promise<void>}
 */
async function removeProbeRules(page: Page): Promise<void> {
    await page.goto(adminUrl('catalog_rule/promo_catalog/'), { waitUntil: 'domcontentloaded' });
    const hrefs = await page.locator('tr', { hasText: RULE_PREFIX }).locator('a[href*="/id/"]')
        .evaluateAll((links) => links.map((link) => (link as HTMLAnchorElement).href));
    const ids = new Set(hrefs.map((href) => (href.match(/\/id\/(\d+)/) ?? [])[1]).filter(Boolean));
    const formKey = await page.locator('input[name="form_key"]').first().inputValue();
    for (const id of ids) {
        await page.request.post(adminUrl('catalog_rule/promo_catalog/delete/'), { form: { id, form_key: formKey } });
    }
}

// Serial: the flash messages these tests read live in the one admin session, so a second test
// loading a page would take the messages the first is waiting for.
test.describe('Marketing buttons', () => {
    test.describe.configure({ mode: 'serial' });

    test.afterEach(async ({ page }) => {
        await removeProbeRules(page);
    });

    test('Apply Rules on the Catalog Price Rule grid applies the rules', async ({ page }) => {
        await page.goto(adminUrl('catalog_rule/promo_catalog/'), { waitUntil: 'domcontentloaded' });

        const apply = page.getByRole('link', { name: 'Apply Rules' });
        await expect(apply).toBeVisible();

        const applied = page.waitForResponse((response) => /promo_catalog\/applyRules/.test(response.url()));
        await apply.click();
        expect((await applied).status()).toBeLessThan(400);

        await expect(page.locator('.nebula-toast-message', { hasText: 'Updated rules applied.' }).first()).toBeVisible();
    });

    test('Save and Apply on the rule form saves the rule and applies the rules', async ({ page }) => {
        await page.goto(adminUrl('catalog_rule/promo_catalog/new/'), { waitUntil: 'domcontentloaded' });
        await fillNewRule(page, `${RULE_PREFIX} ${Date.now()}`);

        const posted = page.waitForRequest((request) => request.method() === 'POST'
            && /promo_catalog\/save\/auto_apply\/1/.test(request.url()));
        await page.getByRole('button', { name: 'Save and Apply' }).click();
        await posted;

        await expect(page.locator('.nebula-toast-message', { hasText: 'You saved the rule.' }).first()).toBeVisible();
        await expect(page.locator('.nebula-toast-message', { hasText: 'Updated rules applied.' }).first()).toBeVisible();
    });

    test('Preview Template on the newsletter queue form shows the newsletter in a dialog', async ({ page }) => {
        await page.goto(adminUrl('newsletter/queue/'), { waitUntil: 'domcontentloaded' });
        const editLink = page.locator('tr', { hasText: QUEUE_SUBJECT }).locator('a[href*="queue/edit"]').first();
        await expect(editLink, 'No seeded newsletter queue: run fixtures/seed.php first.').toBeAttached();
        await page.goto((await editLink.getAttribute('href')) ?? '', { waitUntil: 'domcontentloaded' });

        await page.getByRole('button', { name: 'Preview Template' }).click();

        const dialog = page.locator('dialog[open]');
        await expect(dialog).toBeVisible();
        await expect(dialog.frameLocator('iframe').getByText(QUEUE_BODY)).toBeVisible();
        expect(page.url()).toMatch(/queue\/edit/);
    });
});
