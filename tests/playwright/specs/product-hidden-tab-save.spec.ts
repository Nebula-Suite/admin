import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Save with the only error on an inactive tab.
 *
 * On the tabbed product form the Price field sits on the Commerce tab. A new product with only a
 * name has exactly one error, on a tab that is not shown, and Save used to do nothing visible. The
 * validator now switches to that tab, focuses the field and counts the errors on the tab button.
 *
 * Needs "Use Tabbed Edit Layouts" on. Without it the form has no tabs and the spec fails rather
 * than skips, because a skip reports green with nothing checked.
 */
test.describe('Product form hidden tab save', () => {
  test('Save switches to the tab that holds the error and focuses the field', async ({ page }) => {
    await page.goto(adminUrl('catalog/product/new/set/4/type/simple/'), { waitUntil: 'domcontentloaded' });

    const commerce = page.locator('.nebula-tab', { hasText: 'Commerce' });
    await expect(commerce).toBeVisible();
    await expect(commerce).not.toHaveClass(/is-active/);

    await page.locator('#nebula-eav-name').fill('Hidden tab probe');
    await page.locator('button[data-nebula-save-action]').first().click();

    await expect(commerce).toHaveClass(/is-active/);
    await expect(commerce).toHaveAttribute('data-nebula-tab-errors', '1');
    await expect(page.locator('#nebula-eav-price')).toBeFocused();
    await expect(page.locator('.nebula-field-error-msg')).toHaveText(/Price is required/);
  });

  test('the error count leaves the tab once the field is filled', async ({ page }) => {
    await page.goto(adminUrl('catalog/product/new/set/4/type/simple/'), { waitUntil: 'domcontentloaded' });

    const commerce = page.locator('.nebula-tab', { hasText: 'Commerce' });
    await page.locator('#nebula-eav-name').fill('Hidden tab probe');
    await page.locator('button[data-nebula-save-action]').first().click();
    await expect(commerce).toHaveAttribute('data-nebula-tab-errors', '1');

    await page.locator('#nebula-eav-price').fill('12');
    await expect(commerce).not.toHaveAttribute('data-nebula-tab-errors', /.*/);
  });
});
