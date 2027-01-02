import { execFileSync } from 'child_process';
import * as path from 'path';
import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { expectMessage } from '../support/admin-messages';

const FIXTURE = path.join(__dirname, '..', 'fixtures', 'review-store-views.php');
const NAME = `Playwright views ${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;

/**
 * Runs the fixture and returns what it printed.
 * @param {'seed' | 'review' | 'rating' | 'teardown'} mode
 * @returns {any} the decoded JSON, or null when nothing was printed
 */
function fixture(mode: 'seed' | 'review' | 'rating' | 'teardown'): any {
  return JSON.parse(execFileSync('php', [FIXTURE, mode, NAME], { encoding: 'utf8' }) || 'null');
}

/**
 * Presses the form's save button and waits for the message.
 * @param {Page} page
 * @param {string} message
 * @returns {Promise<void>}
 */
async function save(page: Page, message: string): Promise<void> {
  await page.getByRole('button', { name: /^Save/ }).first().click();
  await expectMessage(page, message);
}

// The storefront looks reviews and ratings up by store view: one stored on "all store views" (0) only is never shown.
test.describe('Store views of reviews and ratings', () => {
  test.afterEach(() => {
    fixture('teardown');
  });

  test('a review saved without a change keeps its store views', async ({ page }) => {
    const { id, views } = fixture('seed');

    await page.goto(adminUrl(`review/product/edit/id/${id}/`), { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.nebula-scope-input:checked')).toHaveCount(views.length);
    await expect(page.locator('[data-scope-all]')).toHaveCount(0);
    await save(page, 'You saved the review.');

    expect(fixture('review')).toEqual([0, ...views]);
  });

  test('a rating is saved on the picked store view, also when 0 is posted with it', async ({ page }) => {
    await page.goto(adminUrl('nebula/rating/new/'), { waitUntil: 'domcontentloaded' });
    await page.getByLabel('Default Value').fill(NAME);
    await expect(page.locator('[data-scope-all]')).toHaveCount(0);
    const view = page.locator('.nebula-scope-input').first();
    const picked = Number(await view.getAttribute('value'));
    await view.check({ force: true });
    await view.evaluate((input) => {
      const zero = document.createElement('input');
      zero.type = 'hidden';
      zero.name = (input as HTMLInputElement).name;
      zero.value = '0';
      input.before(zero);
    });
    await save(page, 'You saved the rating.');

    const saved = fixture('rating');
    expect(saved.stores).toEqual([0, picked]);

    await page.goto(adminUrl(`nebula/rating/edit/id/${saved.id}/`), { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.nebula-scope-input:checked')).toHaveCount(1);
    await save(page, 'You saved the rating.');
    expect(fixture('rating').stores).toEqual([0, picked]);
  });
});
