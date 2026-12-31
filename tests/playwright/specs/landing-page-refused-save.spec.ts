import { test, expect, Locator, Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * A refused landing page save gives the author their input back.
 *
 * The server refuses the URL key of a CMS page every Magento install ships. Nothing is saved, so
 * there is nothing to clean up.
 */
const VALUES: Record<string, string> = {
    title: 'Refused save name',
    heading: 'Refused save heading',
    url_key: 'enable-cookies',
    hub_title: 'Refused list heading',
    meta_title: 'Refused meta title',
    meta_description: 'Refused meta description',
    meta_keywords: 'refused, keywords',
    canonical_url: 'https://example.com/refused',
};
const SELECTS: Record<string, string> = {
    display_mode: 'content',
    robots: 'NOINDEX,NOFOLLOW',
    canonical_mode: 'custom',
    window_redirect_type: '302',
    layout: '1column',
};
const DATES: Record<string, string> = {
    active_from: '2030-03-04T13:05',
    active_to: '2030-11-12T23:45',
};
const BODY = 'Body copy of a refused save';

/**
 * Brings a field into view: its section opened, its tab picked on the tabbed edit layout.
 *
 * @param {Page} page
 * @param {Locator} control
 * @returns {Promise<void>}
 */
async function reveal(page: Page, control: Locator): Promise<void> {
    await page.locator('details').evaluateAll((sections) => sections.forEach((s) => s.setAttribute('open', '')));

    const tabs = page.locator('[data-nebula-tab-id]');
    for (let i = 0; !(await control.isVisible()) && i < (await tabs.count()); i++) {
        await tabs.nth(i).click();
        await control.waitFor({ timeout: 1000 }).catch(() => {});
    }
}

test('a refused save of a new landing page keeps what was typed', async ({ page }) => {
    await page.goto(adminUrl('nebula_landing/page/'), { waitUntil: 'domcontentloaded' });
    await page.getByRole('link', { name: /new landing page/i }).first().click();
    await expect(page.locator('#nebula-field-title')).toBeVisible();

    const guide = page.getByRole('dialog', { name: /how to build this page/i });
    if (await guide.isVisible()) {
        await guide.getByRole('button').first().click();
        await expect(guide).toBeHidden();
    }

    // A shop with one store view has no "All store views" switch, only that view, already ticked.
    const views = page.locator('.nebula-scope-input');
    const storeScope = (await views.count()) === 1 ? views : page.locator('[data-scope-all]');
    await reveal(page, storeScope);
    await storeScope.check();

    for (const [field, value] of Object.entries(SELECTS)) {
        await reveal(page, page.locator(`#nebula-field-${field}`));
        await page.locator(`#nebula-field-${field}`).selectOption(value);
    }
    for (const [field, value] of Object.entries({ ...VALUES, ...DATES })) {
        await reveal(page, page.locator(`#nebula-field-${field}`));
        await page.locator(`#nebula-field-${field}`).fill(value);
    }
    const enabled = page.locator('[role="switch"][aria-label*="Enabled"]');
    await reveal(page, enabled);
    await enabled.click();
    await expect(enabled).toHaveAttribute('aria-checked', 'false');

    const editor = page.locator('.ql-editor').first();
    await reveal(page, editor);
    await editor.click();
    await page.keyboard.type(BODY);

    await page.getByRole('button', { name: /save & continue/i }).first().click();
    await expect(page.getByText('is already used by a').first()).toBeAttached();

    for (const [field, value] of Object.entries({ ...VALUES, ...SELECTS, ...DATES })) {
        await expect(page.locator(`#nebula-field-${field}`), field).toHaveValue(value);
    }
    await expect(enabled).toHaveAttribute('aria-checked', 'false');
    await expect(storeScope, 'store view').toBeChecked();
    await expect(editor).toContainText(BODY);

    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator('#nebula-field-title'), 'the input is given back once').toHaveValue('');
});
