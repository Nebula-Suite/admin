import { test, expect, type Page } from '@playwright/test';
import { adminUrl, env } from '../support/env';

/**
 * The Save & Activate button on the integration form saves the integration and activates it,
 * which core only does through a popup chain this form does not render.
 */
const NAME = `nebula_probe_${Date.now().toString(36)}`;

let probeId = '';

test.afterEach(async ({ page }) => {
    await removeProbe(page);
});

test('Save & Activate creates an active integration', async ({ page }) => {
    await page.goto(adminUrl('admin/integration/new/'));
    await page.locator('#nebula-field-name').fill(NAME);
    await page.locator('#nebula-field-current_password').fill(env.adminPassword);

    await page.getByRole('button', { name: /Save & Activate/ }).click();
    await page.waitForURL(/\/admin\/integration\/(?!new)/);

    await expect(page.locator('body')).toContainText(`The integration '${NAME}' has been activated.`);
    const row = page.locator('tr', { hasText: NAME });
    await expect(row).toContainText('Active');
    await expect(row).not.toContainText('Inactive');

    probeId = await probeIdFromGrid(page);
});

/**
 * Reads the probe integration id from its grid row.
 *
 * @param {import('@playwright/test').Page} page
 * @returns {Promise<string>}
 */
async function probeIdFromGrid(page: Page): Promise<string> {
    const row = page.locator('tr', { hasText: NAME });
    return row.locator('[data-id], a[href*="/id/"]').first().evaluate((el) => {
        const href = (el as HTMLAnchorElement).href || '';
        return (href.match(/\/id\/(\d+)/) || [])[1] || (el as HTMLElement).dataset.id || '';
    }).catch(() => '');
}

/**
 * Deletes the probe integration, also when an assertion failed before the id was read.
 *
 * @param {import('@playwright/test').Page} page
 * @returns {Promise<void>}
 */
async function removeProbe(page: Page): Promise<void> {
    await page.goto(adminUrl('admin/integration/'));
    const id = probeId || (await probeIdFromGrid(page));
    if (!id) {
        return;
    }
    await page.request.post(adminUrl('admin/integration/delete/'), {
        form: { id, form_key: await page.locator('input[name="form_key"]').first().inputValue() },
    });
}
