import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Create Order on the customer screen (#139).
 *
 * Magento declares it as a button on the `customer_form` UI component, and
 * `customer_index_edit.xml` removes that component outright — so the control
 * rendered nowhere and nothing reported it. Nebula declares its own in
 * `settings.buttons`, which only reaches the toolbar because `EavForm` now
 * answers `getCustomButtons()`; form-shell asks for it with `method_exists`,
 * so the previous silence had no error to find.
 *
 * The customer is read off the grid rather than hardcoded: an id that does not
 * exist renders "New Customer", where the button is correctly absent, and the
 * spec would then be proving nothing.
 */

/** @returns the entity id of the first customer the grid lists. */
async function firstCustomerId(page: import('@playwright/test').Page): Promise<string> {
    await page.goto(adminUrl('customer/index/'), { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(1500);

    const id = await page.evaluate(() => {
        const link = Array.from(document.querySelectorAll<HTMLAnchorElement>('a[href*="customer/index/edit"]'))
            .map((a) => a.href.match(/customer\/index\/edit\/id\/(\d+)/)?.[1])
            .find((candidate): candidate is string => candidate !== undefined);

        return link ?? '';
    });

    expect(id, 'The customer grid listed no editable customer.').not.toBe('');

    return id;
}

test('the customer screen offers Create Order, pointed at the order-create flow', async ({ page }) => {
    const customerId = await firstCustomerId(page);

    const response = await page.goto(adminUrl(`customer/index/edit/id/${customerId}`), {
        waitUntil: 'domcontentloaded',
    });
    expect(response?.status()).toBe(200);
    await page.waitForTimeout(1000);

    const button = page.getByRole('link', { name: 'Create Order', exact: true });

    await expect(button).toBeVisible();
    await expect(button).toHaveAttribute('href', new RegExp(`order_create/start.*customer_id/${customerId}`));
});

test('pressing it lands on the order-create page for that customer', async ({ page }) => {
    const customerId = await firstCustomerId(page);

    await page.goto(adminUrl(`customer/index/edit/id/${customerId}`), { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(1000);

    await page.getByRole('link', { name: 'Create Order', exact: true }).click();
    await page.waitForLoadState('domcontentloaded');

    // `start` clears the session quote and redirects into `sales/order_create/index`.
    await expect(page).toHaveURL(/sales\/order_create/);

    // Scoped to the customer, which is the whole point of entering from their
    // screen rather than from the Orders grid.
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(/Create New Order for /);

    // On a multi-store install core asks which store view before it will build
    // a quote, and the order shell stays hidden until it is answered. Answer it
    // rather than asserting past it: an install with one store view never shows
    // the question and goes straight to the shell.
    const storePicker = page.locator('a[href*="order_create/index/store_id"]').first();

    if (await storePicker.isVisible()) {
        await storePicker.click();
        await page.waitForLoadState('domcontentloaded');
    }

    // The Nebula create-order shell, not core's legacy one: `data.phtml` owns
    // `.nebula-order-grid`, and its absence would mean the flow landed somewhere
    // that only looks right in a URL.
    await expect(page.locator('.nebula-order-grid')).toBeVisible();
});
