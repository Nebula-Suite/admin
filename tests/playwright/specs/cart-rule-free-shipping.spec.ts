import { test, expect, type Page } from '@playwright/test';
import { env } from '../support/env';

/**
 * The cart rule form's Free Shipping field (admin#68): each option saves and loads back, so a
 * rule with free shipping is no longer cleared by the next plain save.
 */

const FIELD = '#nebula-field-simple_free_shipping';

const OPTIONS = [
    { value: '0', label: 'No' },
    { value: '1', label: 'For matching items only' },
    { value: '2', label: 'For shipment with matching items' },
];

/**
 * Opens the new cart rule form through the Marketing menu link, which carries its secret key.
 *
 * @param page a signed-in page
 * @returns {Promise<void>}
 */
async function openNewRule(page: Page): Promise<void> {
    const href = await page.locator('a[href*="sales_rule/promo_quote"]').first().getAttribute('href');
    expect(href, 'no Cart Price Rules link in the admin menu').not.toBeNull();
    await page.goto(href as string);
    await page.locator('a[href*="sales_rule/promo_quote/new"], a:has-text("Add New Rule")').first().click();
}

/**
 * Deletes the rule open in the edit form through the Nebula confirm dialog.
 *
 * @param page a page on a saved rule's edit form
 * @returns {Promise<void>}
 */
async function deleteOpenRule(page: Page): Promise<void> {
    await page.locator('button.nebula-btn--danger:has-text("Delete")').first().click();
    await page.locator('#nebula-confirm-dialog [data-nebula-confirm-confirm]').click();
    await page.waitForURL(/sales_rule\/promo_quote\/(index|$)/);
}

test.describe('cart rule Free Shipping field', () => {
    test('each option is saved and shown again', async ({ page }) => {
        await page.goto(env.adminUrl);

        for (const option of OPTIONS.slice().reverse()) {
            await openNewRule(page);
            await expect(page.locator(FIELD)).toBeVisible();
            for (const { label } of OPTIONS) {
                await expect(page.locator(FIELD).locator('option', { hasText: label })).toHaveCount(1);
            }
            await expect(page.locator(FIELD)).toHaveValue('0');

            try {
                await page.fill('#nebula-field-name', `pw-free-shipping-${option.value}-${Date.now()}`);
                await page.locator('input.nebula-checkbox').nth(0).check();
                await page.locator('input.nebula-checkbox').nth(1).check();
                await page.locator('#nebula-field-coupon_type').selectOption({ label: 'No Coupon' });
                await page.locator('#nebula-field-simple_action').selectOption('by_percent');
                await page.fill('#nebula-field-discount_amount', '10');
                await page.locator(FIELD).selectOption(option.value);
                await page.locator('button:has-text("Save")').first().click();

                await expect(page.locator(FIELD)).toHaveValue(option.value);
                await page.reload();
                await expect(page.locator(FIELD)).toHaveValue(option.value);
            } finally {
                if (/promo_quote\/edit/.test(page.url())) {
                    await deleteOpenRule(page);
                }
            }
        }
    });
});
