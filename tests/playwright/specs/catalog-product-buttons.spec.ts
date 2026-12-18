import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { currentMessages } from '../support/admin-messages';

/**
 * The product edit buttons Nebula rebuilt from core (Save & New, Save & Duplicate, New Category),
 * and the attribute set Reset it dropped on purpose. Each rebuilt button is clicked and the effect
 * is read back: where it lands, what core says, and what the page now holds. Core's message is
 * polled from the click (see support/admin-messages.ts), because the toast layer removes it within
 * seconds.
 *
 * Needs "Use Tabbed Edit Layouts" on, like product-hidden-tab-save.spec.ts. Each test saves its
 * own products under a unique name and deletes nothing it did not create.
 */
const NEW_PRODUCT = 'catalog/product/new/set/4/type/simple/';

async function fillRequired(page: Page, name: string): Promise<void> {
  await page.locator('#nebula-eav-name').fill(name);
  await page.locator('#nebula-eav-sku').fill(name);
  await page.locator('.nebula-tab', { hasText: 'Commerce' }).click();
  await page.locator('#nebula-eav-price').fill('12');
}

/**
 * Polls from the click until core says `text`. Not the first message of any kind: an unrelated
 * alert on the page can answer first, and the saved message is the one under test.
 */
async function expectMessage(page: Page, text: string): Promise<void> {
  await expect.poll(async () => (await currentMessages(page)).join(' '), { timeout: 20_000, intervals: [100] })
    .toContain(text);
}

async function openNewCategory(page: Page): Promise<void> {
  await page.locator('summary', { hasText: 'Categories' }).click();
  await page.locator('[data-nebula-new-category]').click();
}

test.describe('Product edit rebuilt buttons', () => {
  test('Save & New saves the product and opens an empty new product form', async ({ page }) => {
    const name = `Save and new ${Date.now()}`;
    await page.goto(adminUrl(NEW_PRODUCT), { waitUntil: 'domcontentloaded' });
    await fillRequired(page, name);

    await page.locator('button[data-nebula-save-back="new"]').click();
    await expectMessage(page, 'You saved the product.');
    await expect(page).toHaveURL(/catalog\/product\/new\//);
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
    await expectMessage(page, 'You duplicated the product.');
    await expect(page).toHaveURL(/catalog\/product\/edit\/id\/(\d+)/);
    const duplicate = page.url().match(/\/id\/(\d+)/)![1];
    expect(duplicate).not.toBe(original);
    await expect(page.locator('#nebula-eav-name')).toHaveValue(name);
    await expect(page.locator('#nebula-eav-sku')).not.toHaveValue(name);

    await page.goto(adminUrl(`catalog/product/edit/id/${original}/`), { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#nebula-eav-sku')).toHaveValue(name);
    await expect(page.getByRole('combobox', { name: /Enable Product/ })).toHaveValue('1');
  });

  test('New Category creates the category and ticks it on the product', async ({ page }) => {
    const category = `Pw category ${Date.now()}`;
    await page.goto(adminUrl(NEW_PRODUCT), { waitUntil: 'domcontentloaded' });

    await openNewCategory(page);
    const form = page.locator('[data-nebula-new-category-form]');
    await expect(form).toBeVisible();
    await form.getByLabel('Category Name').fill(category);
    await form.getByRole('button', { name: 'Create Category' }).click();

    await expect(form).toBeHidden();
    const chip = page.locator('[x-data^="nebulaMultiselect"]').getByText(category).first();
    await expect(chip).toBeVisible();
    await expect(page.locator('input[name="product[category_ids][]"]').last()).toHaveValue(/\d+/);
  });

  test('a refused New Category keeps the dialog open without a name', async ({ page }) => {
    await page.goto(adminUrl(NEW_PRODUCT), { waitUntil: 'domcontentloaded' });

    await openNewCategory(page);
    const form = page.locator('[data-nebula-new-category-form]');
    await form.getByRole('button', { name: 'Create Category' }).click();

    await expect(form).toBeVisible();
  });
});

test.describe('Product edit Delete', () => {
  test('deletes the product the test created and lands on the grid with core\'s message', async ({ page }) => {
    const name = `Pw delete ${Date.now()}`;
    await page.goto(adminUrl(NEW_PRODUCT), { waitUntil: 'domcontentloaded' });
    await fillRequired(page, name);
    await page.locator('button[data-nebula-save-action]').first().click();
    await expect(page).toHaveURL(/catalog\/product\/edit\/id\/(\d+)/);
    const id = page.url().match(/\/id\/(\d+)/)![1];

    await page.getByRole('button', { name: 'Delete', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Delete', exact: true }).click();

    await expectMessage(page, 'You deleted the product.');
    await expect(page).toHaveURL(/catalog\/product\/?(index\/)?(\?|$|key)/);

    const gone = await page.goto(adminUrl(`catalog/product/edit/id/${id}/`), { waitUntil: 'domcontentloaded' });
    expect(page.url(), 'a deleted product has no edit form to stay on').not.toMatch(new RegExp(`/edit/id/${id}/`));
    expect(gone?.status()).toBeLessThan(400);
  });
});

test.describe('Attribute set edit', () => {
  test('has no Reset button, Back is the way out', async ({ page }) => {
    await page.goto(adminUrl('catalog/product_set/edit/id/4/'), { waitUntil: 'domcontentloaded' });

    await expect(page.getByRole('link', { name: 'Back' }).first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Reset' })).toHaveCount(0);
  });
});
