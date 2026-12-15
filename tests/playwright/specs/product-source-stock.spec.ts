import { test, expect, Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Stock per source on the product form, on a shop with more than one source (#390).
 *
 * The form used to show a single quantity there. It was posted and then lost: with more than one source
 * core saves stock only from `sources[assigned_sources]`, and the save guard refills the stored rows
 * whenever that is absent. Every save reported success. So this saves a quantity through the real save
 * controller and reads it back from a fresh load of the form, which renders the stored source items.
 *
 * Needs a shop with two or more sources and a product assigned to them. Set
 * NEBULA_MULTI_SOURCE_PRODUCT_ID to that product's id; without it the spec skips, because on a
 * single-source shop there are no source rows to find, and a skip is not a pass.
 */
const PRODUCT_ID = process.env.NEBULA_MULTI_SOURCE_PRODUCT_ID;

async function openProduct(page: Page) {
    await page.goto(adminUrl(`catalog/product/edit/id/${PRODUCT_ID}`), { waitUntil: 'networkidle' });
    await page.evaluate(() => document.querySelectorAll('details').forEach((d) => d.setAttribute('open', '')));

    return page.locator('[data-nebula-source-stock] [data-nebula-source-qty]');
}

async function saveAndContinue(page: Page) {
    await Promise.all([
        page.waitForResponse((r) => /catalog\/product\/save/.test(r.url()) && r.request().method() === 'POST'),
        page.getByRole('button', { name: 'Save & Continue' }).first().click(),
    ]);
    await page.waitForLoadState('networkidle');
    await expect(page.getByText('You saved the product.').locator('visible=true').first()).toBeVisible();
}

test.describe('product stock per source', () => {
    test.skip(!PRODUCT_ID, 'NEBULA_MULTI_SOURCE_PRODUCT_ID is not set: this needs a shop with two sources');

    test('a quantity typed for a source is stored', async ({ page }) => {
        const quantities = await openProduct(page);

        await expect(quantities, 'one row per assigned source').not.toHaveCount(0);
        await expect(page.locator('[name="product[quantity_and_stock_status][qty]"]'),
            'the single quantity cannot take effect with more than one source').toHaveCount(0);

        const original = await quantities.first().inputValue();
        const marker = String(700 + Math.floor(Math.random() * 200));

        try {
            await quantities.first().fill(marker);
            await saveAndContinue(page);

            const reloaded = await openProduct(page);
            await expect(reloaded.first()).toHaveValue(marker);
        } finally {
            const restore = await openProduct(page);
            await restore.first().fill(original);
            await saveAndContinue(page);
        }
    });
});
