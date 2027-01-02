import { execFileSync } from 'child_process';
import * as path from 'path';
import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { currentMessages } from '../support/admin-messages';
import { NebulaGridPage } from '../pages/NebulaGridPage';

const FIXTURE = path.join(__dirname, '..', 'fixtures', 'review-row.php');
const TITLE = `Playwright review ${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;

/**
 * Runs the review fixture and returns what it printed.
 * @param mode - `find` prints the saved row as JSON, `teardown` removes it
 * @returns the fixture's standard output
 */
function review(mode: 'find' | 'teardown'): string {
  return execFileSync('php', [FIXTURE, mode, TITLE], { encoding: 'utf8' });
}

/**
 * Picks the first product in the dialog, fills every field and saves.
 * @param page - a page with the New Review dialog open
 * @returns the text of the picked product row
 */
async function saveReview(page: Page): Promise<string> {
  const dialog = page.locator('.nebula-review-actions form');
  await dialog.getByRole('button', { name: 'Select Product' }).click();
  const first = page.locator('.nebula-picker-row').first();
  const picked = await first.innerText();
  await first.click();

  await dialog.getByLabel('Nickname').fill('Lane');
  await dialog.getByLabel('Summary of Review').fill(TITLE);
  await dialog.getByLabel('Review', { exact: false }).last().fill('Saved by a click test.');
  await dialog.getByLabel('Status').selectOption({ label: 'Approved' });
  await dialog.getByRole('button', { name: '4 / 5' }).first().click();
  await dialog.getByRole('button', { name: 'Save Review' }).click();

  return picked;
}

test.describe('New Review', () => {
  test.afterEach(() => {
    review('teardown');
  });

  test('filtering after the old New Review page does not reopen the dialog', async ({ page }) => {
    await page.goto(adminUrl('review/product/new'), { waitUntil: 'domcontentloaded' });
    const dialog = page.locator('.nebula-review-actions form');
    await expect(dialog).toBeVisible();
    await expect(page).not.toHaveURL(/new_review/);
    await page.keyboard.press('Escape');

    const grid = new NebulaGridPage(page);
    await grid.applyTextFilter('sku', TITLE);
    await page.waitForURL(/filters/);
    await grid.expectLoaded();
    await expect(dialog).toBeHidden();
  });

  test('the old New Review page opens the dialog, and it saves the picked product', async ({ page }) => {
    await page.goto(adminUrl('review/product/new'), { waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/review\/product\/index/);

    const picked = await saveReview(page);

    await expect.poll(async () => (await currentMessages(page)).join(' '), { timeout: 20_000, intervals: [100] })
      .toContain('You saved the review.');
    const row = JSON.parse(review('find'));
    expect(row).toMatchObject({ nickname: 'Lane', detail: 'Saved by a click test.', status_id: '1', votes: ['4'] });
    expect(picked).toContain(row.sku);
  });

  test('Delete on the review form removes the review', async ({ page }) => {
    await page.goto(adminUrl('review/product/new'), { waitUntil: 'domcontentloaded' });
    await saveReview(page);
    await expect.poll(() => review('find'), { timeout: 20_000 }).not.toBe('null');

    await page.goto(adminUrl(`review/product/edit/id/${JSON.parse(review('find')).review_id}/`), { waitUntil: 'domcontentloaded' });
    await page.getByRole('button', { name: 'Delete', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Delete', exact: true }).click();
    await expect.poll(() => review('find'), { timeout: 20_000 }).toBe('null');
  });
});
