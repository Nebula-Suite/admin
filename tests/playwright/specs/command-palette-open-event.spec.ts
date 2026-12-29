import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * The public window events other modules use to open and close the Cmd-K palette without
 * simulating the keyboard shortcut.
 */
test.describe('the Cmd-K palette opens and closes on window events', () => {
    test.beforeEach(async ({ page }) => {
        await page.goto(adminUrl('admin/dashboard/'), { waitUntil: 'domcontentloaded' });
        await page.locator('dialog.nebula-palette').waitFor({ state: 'attached' });
    });

    test('nebula:command-palette:open opens it and focuses the search input', async ({ page }) => {
        const dialog = page.locator('dialog.nebula-palette');
        await expect(dialog).toBeHidden();

        await page.evaluate(() => window.dispatchEvent(new CustomEvent('nebula:command-palette:open')));

        await expect(dialog).toBeVisible();
        await expect(dialog.locator('input').first()).toBeFocused();
    });

    test('nebula:command-palette:close closes it again', async ({ page }) => {
        const dialog = page.locator('dialog.nebula-palette');
        await page.evaluate(() => window.dispatchEvent(new CustomEvent('nebula:command-palette:open')));
        await expect(dialog).toBeVisible();

        await page.evaluate(() => window.dispatchEvent(new CustomEvent('nebula:command-palette:close')));

        await expect(dialog).toBeHidden();
    });

    test('Cmd-K still opens it', async ({ page }) => {
        await page.keyboard.press('ControlOrMeta+k');

        await expect(page.locator('dialog.nebula-palette')).toBeVisible();
    });
});
