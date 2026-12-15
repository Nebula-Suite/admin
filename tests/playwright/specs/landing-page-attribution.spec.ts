import { test, expect, Page } from '@playwright/test';
import { adminPath as ADMIN_PATH } from '../support/env';

/**
 * Revenue attribution, end to end: landing page → beacon → order → money on the admin grid.
 *
 * WHY THIS IS A BROWSER TEST AND NOT A UNIT TEST. Attribution is a chain of four things that each
 * pass on their own and only mean something together: the beacon writes a touch into the PHP
 * session, the checkout places an order in that same session, an observer links the two, and the
 * grid joins the result. Every link had unit tests. The chain was still broken for months, because
 * the observer listened to `sales_order_place_after`, which Magento dispatches inside
 * Order::place() BEFORE the order is saved — so the order had no id, the observer's own guard
 * bailed, and not one order was ever attributed. Nothing errored and nothing logged. A unit test
 * could not see it: a test hands the observer an order that already has an id, which is exactly the
 * condition the real event could not meet.
 *
 * The only oracle that can catch that class of failure is a real order placed by a real browser
 * session, followed by reading the number a merchant would read. That is what this does, and it is
 * why the marketing page called attribution a half circle until 2026-09-04.
 *
 * WHAT IT DELIBERATELY DOES NOT DO. It does not stub the session, does not call the touch endpoint
 * directly, and does not assert on the attribution table. Each of those would move the test closer
 * to the code and further from the claim. The claim is "a shopper who arrives on a landing page and
 * buys something makes that page's revenue go up", so the test arrives, buys, and reads revenue.
 *
 * Its own session state: the storefront half must run signed out, and the admin half needs the
 * stored super-admin session. They cannot share a browser context, so the admin read happens in a
 * second context created from the saved storage state.
 */

/** A landing page that lists at least one in-stock, simple product. */
const LANDING_PAGE_URL_KEY = process.env.LP_ATTRIBUTION_PAGE || 'bags-for-the-gym';

const SHIPPING = {
    firstname: 'Playwright',
    lastname: 'Attribution',
    street: '1 Integration Way',
    postcode: '1011AB',
    city: 'Amsterdam',
    telephone: '0612345678',
    country: 'NL',
};

/** Reads a money cell like "€79.00" or "$1,234.50" as a number. */
function money(text: string): number {
    const cleaned = text.replace(/[^0-9.,-]/g, '').replace(/,/g, '');
    const value = Number.parseFloat(cleaned);

    return Number.isFinite(value) ? value : 0;
}

/**
 * Revenue the admin grid currently shows for the landing page under test.
 *
 * Read from the grid rather than from the database on purpose: the join, the column and the
 * currency formatting are part of the claim. A row that exists but never reaches the screen is
 * still a broken promise.
 */
/**
 * Open the landing page grid the way an admin does, by following the menu link.
 *
 * NOT a constructed URL, and that is why this spec could never have passed. Magento appends a
 * per-session secret key to admin URLs when `admin/security/use_form_key` is on, and rejects any
 * admin URL without one by redirecting to the dashboard. A hand-built
 * `/{admin}/nebula_landing/page/index/` therefore lands on the dashboard, the grid is never on
 * screen, and the failure reads as "no row for that page" rather than "you are not on the grid".
 * Measured 2026-09-12, the first time this spec was ever executed.
 *
 * Following the menu link takes whatever key the session holds, so it works on installs with the
 * setting on or off, and on a custom admin front name, without the suite knowing which.
 */
async function openLandingPageGrid(page: Page): Promise<void> {
    if (!page.url().includes(`/${ADMIN_PATH}/`)) {
        await page.goto(`/${ADMIN_PATH}/`, { waitUntil: 'domcontentloaded' });
    }

    const menuLink = page.locator('a[href*="nebula_landing/page"]').first();
    await expect(
        menuLink,
        'No Landing Pages link in the admin menu — is Nebula_LandingPage enabled for this role?',
    ).toBeAttached({ timeout: 15_000 });

    await menuLink.evaluate((el: HTMLAnchorElement) => el.click());
    await page.waitForLoadState('domcontentloaded');
}

async function revenueOnGrid(page: Page): Promise<number> {
    await openLandingPageGrid(page);

    const row = page.locator('tbody tr', { hasText: LANDING_PAGE_URL_KEY }).first();
    await expect(row, `No landing page row for "${LANDING_PAGE_URL_KEY}" in the admin grid.`).toBeVisible();

    const cells = row.locator('td');
    const count = await cells.count();

    // Located by the header's position rather than a fixed index: Pro adds two columns to this grid
    // and a merchant can hide any of them, so a hardcoded nth() is wrong the first time somebody
    // uses the Columns control.
    const headers = page.locator('thead th');
    const headerCount = await headers.count();
    let revenueIndex = -1;

    for (let i = 0; i < headerCount; i++) {
        const label = ((await headers.nth(i).innerText()) || '').trim().toLowerCase();
        if (label.startsWith('revenue')) {
            revenueIndex = i;
            break;
        }
    }

    expect(revenueIndex, 'The grid has no Revenue column — Nebula Pro is not installed.').toBeGreaterThan(-1);
    expect(revenueIndex).toBeLessThan(count);

    return money((await cells.nth(revenueIndex).innerText()) || '');
}

/** Arrive on the landing page and let the beacon record the touch. */
async function arriveOnLandingPage(page: Page): Promise<string> {
    const beaconResponse = page.waitForResponse(
        (r) => r.url().includes('nebula_landing_track/track/touch'),
        { timeout: 15_000 },
    );

    await page.goto(`/${LANDING_PAGE_URL_KEY}`, { waitUntil: 'domcontentloaded' });

    const response = await beaconResponse;
    expect(
        response.status(),
        'The attribution beacon did not return 204. Nothing after this point can attribute.',
    ).toBe(204);

    // With Pro installed its product list fills the slot, so the free list's own link class is absent.
    const product = page.locator('a[href*="nebula-pw-lp-"]').first();
    await expect(product, 'The landing page lists no products, so nothing can be bought from it.').toBeVisible();

    return (await product.getAttribute('href')) || '';
}

async function addToCart(page: Page, productUrl: string): Promise<void> {
    await page.goto(productUrl, { waitUntil: 'domcontentloaded' });

    const form = page.locator('form[action*="checkout/cart/add"]').first();
    await expect(form, 'No add-to-cart form: the product is not simple, or is out of stock.').toBeVisible();

    await Promise.all([
        page.waitForURL(/./, { timeout: 30_000 }),
        form.locator('button[type="submit"]').first().click(),
    ]);

    await expect(
        page.locator('body'),
        'The product was not added to the cart.',
    ).toContainText(/added .* to your shopping cart/i, { timeout: 15_000 });
}

async function checkoutAsGuest(page: Page, email: string): Promise<void> {
    await page.goto('/checkout/', { waitUntil: 'domcontentloaded' });

    await page.fill('#checkout-email', email);
    // The CI shop has no default country, so the form opens on the US, where a region is required.
    await page.selectOption('#sa-country', SHIPPING.country);
    await page.fill('#sa-firstname', SHIPPING.firstname);
    await page.fill('#sa-lastname', SHIPPING.lastname);
    await page.fill('#sa-street', SHIPPING.street);
    await page.fill('#sa-postcode', SHIPPING.postcode);
    await page.fill('#sa-city', SHIPPING.city);
    await page.fill('#sa-telephone', SHIPPING.telephone);

    // Shipping methods are fetched once the address is complete, so the radio does not exist yet.
    const shipping = page.locator('input[type="radio"][id*="flatrate"], input[type="radio"]').first();
    await expect(shipping, 'No shipping method was offered for that address.').toBeVisible({ timeout: 30_000 });
    await shipping.check();

    const toPayment = page.getByRole('button', { name: /continue to payment/i });
    await expect(toPayment).toBeEnabled({ timeout: 30_000 });
    await toPayment.click();

    const placeOrder = page.getByRole('button', { name: /place order/i });
    await expect(placeOrder, 'The checkout never reached the payment step.').toBeVisible({ timeout: 30_000 });
    await placeOrder.click();

    await page.waitForURL(/checkout\/onepage\/success/, { timeout: 60_000 });
    await expect(page.locator('body')).toContainText(/thank you/i);
}

test.describe('landing page revenue attribution', () => {
    // The storefront half must be anonymous. Inheriting the stored admin session would put an admin
    // cookie on storefront requests and prove nothing about a shopper.
    test.use({ storageState: { cookies: [], origins: [] } });

    test('an order that started on a landing page shows as that page revenue', async ({ page, browser }) => {
        test.slow();

        // Read the starting figure through a separate, authenticated context.
        const adminContext = await browser.newContext({ storageState: 'auth/admin.json' });
        const adminPage = await adminContext.newPage();
        const before = await revenueOnGrid(adminPage);

        const productUrl = await arriveOnLandingPage(page);
        await addToCart(page, productUrl);

        const orderTotalText = await page
            .locator('body')
            .innerText()
            .then((t) => t.match(/Order Total[^\d]*([\d.,]+)/i)?.[1] ?? '');

        await checkoutAsGuest(page, `attribution+${Date.now()}@qa.seed.test`);

        const after = await revenueOnGrid(adminPage);

        // Greater, not equal to a computed total: the store may have tax or a shipping charge this
        // test does not model, and pinning the exact figure would make it fail on a config change
        // that has nothing to do with attribution. What must be true is that the number MOVED —
        // which is precisely what was false while the observer listened to the wrong event.
        expect(
            after,
            `Revenue for "${LANDING_PAGE_URL_KEY}" did not move after an order placed from it `
            + `(was ${before}, now ${after}${orderTotalText ? `, order total ${orderTotalText}` : ''}). `
            + 'Attribution is broken: check that RecordOrderAttribution listens to an event that '
            + 'fires AFTER the order is saved.',
        ).toBeGreaterThan(before);

        await adminContext.close();
    });
});
