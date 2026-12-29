import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * A refused save of a product that does not exist yet.
 *
 * Core sends the merchant back to the new product form with the input parked in the session. Nebula never
 * read it, so the form came back empty. A taken URL key is the refusal here, because it is refused on the
 * server after core has moved the uploaded picture, which is the hardest state to come back from.
 *
 * Needs "Use Tabbed Edit Layouts" on, like product-hidden-tab-save.spec.ts.
 */
const NEW_PRODUCT = 'catalog/product/new/set/4/type/simple/';
const PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
  'base64',
);

const openTab = (page: Page, name: string) => page.locator('.nebula-tab', { hasText: name }).click();

/** The URL key sits in a panel that can be closed, so it is written without needing it in view. */
async function setUrlKey(page: Page, value: string): Promise<void> {
  await page.locator('#nebula-eav-url_key').evaluate((input: HTMLInputElement, key) => {
    input.value = key;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }, value);
}

async function fillProduct(page: Page, name: string, urlKey: string): Promise<void> {
  await page.goto(adminUrl(NEW_PRODUCT), { waitUntil: 'load' });
  await page.locator('#nebula-eav-name').fill(name);
  await page.locator('#nebula-eav-sku').fill(name);
  await openTab(page, 'Commerce');
  await page.locator('#nebula-eav-price').fill('12.5');
  await setUrlKey(page, urlKey);
}

/** Saves and waits for the page that follows, whichever it is. */
async function save(page: Page): Promise<void> {
  await Promise.all([
    page.waitForEvent('load'),
    page.locator('button[data-nebula-save-action]').first().click(),
  ]);
}

/** The row's own picture answers, so it is neither a placeholder nor a path without a file. */
async function expectPictureServed(page: Page): Promise<void> {
  const url = await page.locator('.nebula-media-row img').getAttribute('src');
  expect(url).toContain('refused');
  expect((await page.request.get(url!)).ok()).toBe(true);
}

test('a refused new product keeps its input and picture, saves after the fix, and leaks into no other form', async ({ page }) => {
  const taken = `refused-${Date.now()}`;
  const name = `${taken}-second`;

  await fillProduct(page, `${taken}-first`, taken);
  await save(page);
  await expect(page).toHaveURL(/catalog\/product\/edit\/id\/\d+/);

  await fillProduct(page, name, taken);
  await page.locator('input[type="file"][x-ref="fileInput"]').first()
    .setInputFiles({ name: 'refused.png', mimeType: 'image/png', buffer: PNG });
  await expect(page.locator('.nebula-media-row')).toHaveCount(1);
  await save(page);

  await expect(page).toHaveURL(/catalog\/product\/new\//);
  await expect(page.locator('#nebula-eav-name')).toHaveValue(name);
  await expect(page.locator('#nebula-eav-sku')).toHaveValue(name);
  await expect(page.locator('#nebula-eav-price')).toHaveValue('12.50');
  await expect(page.locator('#nebula-eav-url_key')).toHaveValue(taken);
  await expect(page.locator('.nebula-media-row')).toHaveCount(1);

  await save(page);
  await expect(page).toHaveURL(/catalog\/product\/new\//);
  await expect(page.locator('.nebula-media-row')).toHaveCount(1);
  await expectPictureServed(page);

  await setUrlKey(page, name);
  await save(page);
  await expect(page).toHaveURL(/catalog\/product\/edit\/id\/\d+/);
  await expect(page.locator('#nebula-eav-name')).toHaveValue(name);
  await expect(page.locator('.nebula-media-row')).toHaveCount(1);
  await expectPictureServed(page);

  await page.goto(adminUrl(NEW_PRODUCT), { waitUntil: 'load' });
  await expect(page.locator('#nebula-eav-name')).toHaveValue('');
  await expect(page.locator('.nebula-media-row')).toHaveCount(0);
});
