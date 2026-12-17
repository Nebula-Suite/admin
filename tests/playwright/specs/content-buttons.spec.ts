import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { currentMessages } from '../support/admin-messages';

/**
 * The Content screens whose core buttons only render with data in place: Design Schedule Delete
 * (needs a saved design change) and the widget instance Add Layout Update (needs a type and a
 * theme picked first). Each test builds its own data and the design change is deleted by the test
 * that checks Delete.
 */
async function pickFirstEnabled(page: Page, selector: string): Promise<void> {
  const value = await page.locator(`${selector} option:not([disabled])`).evaluateAll(
    (options) => (options as HTMLOptionElement[]).find((option) => option.value !== '')!.value,
  );
  await page.locator(selector).selectOption(value);
}

test.describe('Content buttons that need data', () => {
  test('Design Schedule Delete removes the saved design change', async ({ page }) => {
    await page.goto(adminUrl('admin/system_design/new'), { waitUntil: 'domcontentloaded' });
    await expect(page.getByRole('button', { name: 'Delete' })).toHaveCount(0);

    await pickFirstEnabled(page, '#nebula-field-store_id');
    await pickFirstEnabled(page, '#nebula-field-design');
    const year = 2100 + (Date.now() % 800);
    await page.locator('#nebula-field-date_from').fill(`${year}-01-01`);
    await page.locator('#nebula-field-date_to').fill(`${year}-01-02`);
    await page.getByRole('button', { name: 'Save & Continue' }).click();
    await expect(page).toHaveURL(/system_design\/index/);

    await page.locator('tr', { hasText: String(year) }).locator('a[href*="system_design/edit/id/"]').first().click();
    await expect(page).toHaveURL(/system_design\/edit\/id\/(\d+)/);

    await page.getByRole('button', { name: 'Delete', exact: true }).click();
    await page.getByRole('dialog', { name: 'Delete this item?' }).getByRole('button', { name: 'Delete' }).click();

    await expect.poll(async () => (await currentMessages(page)).join(' '), { timeout: 20_000, intervals: [100] })
      .toContain('You deleted the design change.');
    await expect(page).toHaveURL(/system_design\/index/);
    await expect(page.locator('tr', { hasText: String(year) })).toHaveCount(0);
  });

  test('Add Layout Update adds a layout update row once type and theme are chosen', async ({ page }) => {
    await page.goto(adminUrl('admin/widget_instance/new'), { waitUntil: 'domcontentloaded' });
    await page.locator('#nebula-widget-instance-type').selectOption({ index: 1 });
    await page.locator('#nebula-widget-theme').selectOption({ index: 1 });

    await expect(page.locator('#nebula-widget-layout-page-group-0')).toHaveCount(0);
    await page.getByRole('button', { name: /Add Layout Update/ }).click();
    await expect(page.locator('#nebula-widget-layout-page-group-0')).toBeVisible();
    await page.getByRole('button', { name: /Add Layout Update/ }).click();
    await expect(page.locator('#nebula-widget-layout-page-group-1')).toBeVisible();
  });
});
