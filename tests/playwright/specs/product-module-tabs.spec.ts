import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Product form tabs of other modules (Nebula-Suite/admin#58).
 *
 * Needs the two modules in `fixtures/product-tabs`: copy `Acme` to the shop's `app/code`, add
 * `Acme_Tabs` and `Acme_Rows` to `app/etc/config.php` and clean the cache. Also needs "Use Tabbed
 * Edit Layouts" on.
 */
const NEW_PRODUCT = 'catalog/product/new/set/4/type/simple/';

const openAdvanced = async (page: Page): Promise<void> => {
  await page.locator('.nebula-tab', { hasText: 'Advanced' }).click();
  await expect(page.getByLabel('Parcel title')).toBeVisible();
};

test.describe('Product form tabs of other modules', () => {
  test('only what Nebula cannot show is named', async ({ page }) => {
    await page.goto(adminUrl(NEW_PRODUCT));

    await expect(page.locator('[data-nebula-unrendered-tabs]')).toContainText(
      'Acme Price Rows (Acme_Rows); Acme Shipping: Drop off map (Acme_Tabs)',
    );
    await openAdvanced(page);
    await expect(page.getByLabel('Internal note')).toBeVisible();
    await expect(page.getByLabel('Hidden code')).toHaveCount(0);
  });

  test('values survive a save and a reload, and rows are never posted', async ({ page }) => {
    const days = page.getByRole('group', { name: 'Pickup days' });
    const sku = `module-tabs-${Date.now()}`;
    await page.goto(adminUrl(NEW_PRODUCT));
    await page.locator('#nebula-eav-name').fill(sku);
    await page.locator('#nebula-eav-sku').fill(sku);
    await page.locator('.nebula-tab', { hasText: 'Commerce' }).click();
    await page.locator('#nebula-eav-price').fill('12');
    await openAdvanced(page);
    await page.getByLabel('Internal note').fill('note <1>');
    await page.getByLabel('Parcel title').fill('Crate "é"');
    await page.getByLabel('Parcel memo').fill('line 1\nline 2');
    await page.getByLabel('Parcel size').selectOption('l');
    await days.getByLabel('Tuesday').check();
    await page.getByLabel('Fragile').check();
    await page.getByLabel('Valid until').fill('2026-08-01');

    await page.locator('button:has-text("Save & Continue")').first().click();
    await page.waitForURL(/product\/edit/);
    await expect(page.getByText('You saved the product.').first()).toBeAttached();
    await expect(page.getByText('Acme rows were posted.')).toHaveCount(0);

    await openAdvanced(page);
    await expect(page.getByLabel('Internal note')).toHaveValue('note <1>');
    await expect(page.getByLabel('Parcel title')).toHaveValue('Crate "é"');
    await expect(page.getByLabel('Parcel memo')).toHaveValue('line 1\nline 2');
    await expect(page.getByLabel('Parcel size')).toHaveValue('l');
    await expect(days.getByLabel('Monday')).not.toBeChecked();
    await expect(days.getByLabel('Tuesday')).toBeChecked();
    await expect(page.getByLabel('Fragile')).toBeChecked();
    await expect(page.getByLabel('Valid until')).toHaveValue('2026-08-01');
    await expect(page.locator('input[name="product[acme][map]"]')).toHaveValue('51.1,4.2');
    await expect(page.locator('input[name="product[acme][secret]"]')).toHaveValue('H-1');
  });

  test('an empty required field stops the save and its message is tied to it', async ({ page }) => {
    await page.goto(adminUrl(NEW_PRODUCT));
    await page.locator('#nebula-eav-name').fill('Module tab probe');
    await page.locator('.nebula-tab', { hasText: 'Commerce' }).click();
    await page.locator('#nebula-eav-price').fill('12');
    await page.locator('button[data-nebula-save-action]').first().click();

    const title = page.getByLabel('Parcel title');
    await expect(title).toBeFocused();
    await expect(title).toHaveAttribute('aria-invalid', 'true');
    await expect(title).toHaveAccessibleDescription(/Parcel title is required/);
  });
});
