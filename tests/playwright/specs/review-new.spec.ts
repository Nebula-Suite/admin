import { execFileSync } from 'child_process';
import * as path from 'path';
import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { currentMessages } from '../support/admin-messages';

const FIXTURE = path.join(__dirname, '..', 'fixtures', 'review-row.php');
const TITLE = `Playwright review ${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;

/** Runs the review fixture and returns what it printed. */
function review(mode: 'find' | 'teardown'): string {
  return execFileSync('php', [FIXTURE, mode, TITLE], { encoding: 'utf8' });
}

/** Picks the first product in the dialog, fills every field and saves. */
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
});
