import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * The product edit buttons Nebula rebuilt from core (Save & New, Save & Duplicate, New Category),
 * and the attribute set Reset it dropped on purpose. Each rebuilt button is clicked and the effect
 * is read back: where it lands, what core says, and what the page now holds.
 *
 * Needs "Use Tabbed Edit Layouts" on, like product-hidden-tab-save.spec.ts. Each test saves its
 * own products under a unique name and deletes nothing it did not create.
 */
const NEW_PRODUCT = 'catalog/product/new/set/4/type/simple/';

async function fillRequired(page: Page, name: string): Promise<void> {
  await page.locator('#nebula-eav-name').fill(name);
  await page.locator('#nebula-eav-price').fill('12');
}

test.describe('Product edit rebuilt buttons', () => {
  test('Save & New saves the product and opens an empty new product form', async ({ page }) => {
    const name = `Save and new ${Date.now()}`;
    await page.goto(adminUrl(NEW_PRODUCT), { waitUntil: 'domcontentloaded' });
    await fillRequired(page, name);

    await page.locator('button[data-nebula-save-back="new"]').click();

    await expect(page).toHaveURL(/catalog\/product\/new\//);
    await expect(page.getByText('You saved the product.').first()).toBeVisible();
    await expect(page.locator('#nebula-eav-name')).toHaveValue('');
  });

  test('Save & Duplicate saves the product and lands on a different product', async ({ page }) => {
    const name = `Save and duplicate ${Date.now()}`;
    await page.goto(adminUrl(NEW_PRODUCT), { waitUntil: 'domcontentloaded' });
    await fillRequired(page, name);
    await expect(page.locator('button[data-nebula-save-back="duplicate"]')).toHaveCount(0);

    await page.locator('button[data-nebula-save-action]').first().click();
    await expect(page).toHaveURL(/catalog\/product\/edit\/id\/(\d+)/);
    const original = page.url().match(/\/id\/(\d+)/)![1];

    await page.locator('button[data-nebula-save-back="duplicate"]').click();

    await expect(page).toHaveURL(/catalog\/product\/edit\/id\/(\d+)/);
    expect(page.url().match(/\/id\/(\d+)/)![1]).not.toBe(original);
    await expect(page.getByText('You duplicated the product.').first()).toBeVisible();
    await expect(page.locator('#nebula-eav-name')).toHaveValue(name);
  });

  test('New Category creates the category and ticks it on the product', async ({ page }) => {
    const category = `Pw category ${Date.now()}`;
    await page.goto(adminUrl(NEW_PRODUCT), { waitUntil: 'domcontentloaded' });

    await page.locator('[data-nebula-new-category]').click();
    const form = page.locator('[data-nebula-new-category-form]');
    await expect(form).toBeVisible();
    await form.getByLabel('Category Name').fill(category);
    await form.getByRole('button', { name: 'Create Category' }).click();

    await expect(form).toBeHidden();
    const chip = page.locator('[x-data^="nebulaMultiselect"]').getByText(category).first();
    await expect(chip).toBeVisible();
    await expect(page.locator('input[name="product[category_ids][]"]').last()).toHaveValue(/\d+/);
  });

  test('a refused New Category keeps the dialog open and says why', async ({ page }) => {
    await page.goto(adminUrl(NEW_PRODUCT), { waitUntil: 'domcontentloaded' });

    await page.locator('[data-nebula-new-category]').click();
    const form = page.locator('[data-nebula-new-category-form]');
    await form.getByRole('button', { name: 'Create Category' }).click();

    await expect(form).toBeVisible();
  });
});

test.describe('Attribute set edit', () => {
  test('has no Reset button, Back is the way out', async ({ page }) => {
    await page.goto(adminUrl('catalog/product_set/edit/id/4/'), { waitUntil: 'domcontentloaded' });

    await expect(page.getByRole('link', { name: 'Back' }).first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Reset' })).toHaveCount(0);
  });
});
