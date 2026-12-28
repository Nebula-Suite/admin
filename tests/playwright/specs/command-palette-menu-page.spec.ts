import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * A menu page picked in the Cmd-K palette opens that page. With admin secret keys on, a URL without
 * this session's key is redirected to the dashboard with a 200, so the test checks where it landed.
 *
 * Blocks rather than Orders: core's order grid is a public action and opens without a valid key.
 */
test('a menu page picked in the palette opens that page', async ({ page }) => {
    await page.goto(adminUrl('admin/dashboard/'), { waitUntil: 'domcontentloaded' });
    await page.keyboard.press('ControlOrMeta+k');

    const dialog = page.locator('dialog.nebula-palette');
    await expect(dialog).toBeVisible();
    await dialog.locator('input').first().fill('blocks');
    await dialog
        .locator('.nebula-palette__item')
        .filter({ has: page.locator('.nebula-picker-row__title', { hasText: /^\s*Blocks\s*$/ }) })
        .first()
        .click();

    await page.waitForURL(/\/cms\/block\//);
    await expect(page.locator('body')).toHaveClass(/\bcms-block-index\b/);
});
