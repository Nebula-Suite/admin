import { test, expect } from '@playwright/test';
import { env } from '../support/env';

/**
 * Storefront reflection of admin-managed / imported data.
 *
 * The complement to admin-sync.spec.ts: once an entity exists in the admin —
 * created by hand, seeded, or bulk-IMPORTED — the storefront must render it.
 * These tests navigate the storefront BASE_URL (not the admin) and assert on a
 * data-driven element that admin data controls.
 *
 * Two layers:
 *   1. A CMS page — runnable out of the box against fixtures/seed.php's seeded
 *      "nebula-playwright-page".
 *   2. An imported catalog product — a MERCHANT-FILLED template. It is skipped
 *      until you point it at a real imported product (see the TODO + env vars
 *      below), so a bare instance doesn't report a false failure.
 *
 * Runs under the same `chromium` project as the rest of the suite; the admin
 * session it carries is harmless for storefront navigation.
 */

// ---------------------------------------------------------------------------
// Seed-backed CMS page. fixtures/seed.php creates this identifier; override
// STOREFRONT_CMS_IDENTIFIER to assert against a different admin-managed page.
// ---------------------------------------------------------------------------
const CMS_IDENTIFIER = process.env.STOREFRONT_CMS_IDENTIFIER || 'nebula-playwright-page';
// Text known to live in that page's admin-managed content (seed.php sets this).
const CMS_EXPECTED_TEXT = process.env.STOREFRONT_CMS_TEXT || 'Seeded by the Nebula Playwright suite';

// ---------------------------------------------------------------------------
// TODO (merchant): point these at a product your import actually created, then
// this test runs. Provide the storefront URL key of an imported product and a
// snippet of its name/text. Seed a fixture for it (extend fixtures/seed.php or
// run your real import) so the assertion is deterministic.
//   IMPORTED_PRODUCT_URL_KEY  e.g. "nebula-playwright-product"
//   IMPORTED_PRODUCT_NAME     e.g. "Nebula Playwright Product"
//   IMPORTED_PRODUCT_SUFFIX   storefront product URL suffix (default ".html")
// ---------------------------------------------------------------------------
const IMPORTED_PRODUCT_URL_KEY = process.env.IMPORTED_PRODUCT_URL_KEY || '';
const IMPORTED_PRODUCT_NAME = process.env.IMPORTED_PRODUCT_NAME || '';
const IMPORTED_PRODUCT_SUFFIX = process.env.IMPORTED_PRODUCT_SUFFIX ?? '.html';

test.describe('Storefront reflects admin-managed data', () => {
  test('renders an admin-managed CMS page', async ({ page }) => {
    // Storefront URL of a CMS page is its identifier, straight off BASE_URL.
    const response = await page.goto(`${env.baseUrl}/${CMS_IDENTIFIER}`, {
      waitUntil: 'domcontentloaded',
    });

    // Not a 404/500 — the admin-managed page resolves on the storefront.
    expect(response?.status(), `GET /${CMS_IDENTIFIER}`).toBeLessThan(400);

    // The admin-managed content is on the page (proves the admin entity drives
    // the rendered storefront, not just that some page loaded).
    await expect(page.locator('body')).toContainText(CMS_EXPECTED_TEXT);
  });

  test('reflects imported catalog data', async ({ page }) => {
    // TODO (merchant): set IMPORTED_PRODUCT_URL_KEY / IMPORTED_PRODUCT_NAME (see
    // top of file) to a product your import created. Skipped until then so a
    // fresh instance without import fixtures doesn't fail spuriously.
    test.skip(
      !IMPORTED_PRODUCT_URL_KEY || !IMPORTED_PRODUCT_NAME,
      'Set IMPORTED_PRODUCT_URL_KEY and IMPORTED_PRODUCT_NAME to an imported product to enable this test.',
    );

    const response = await page.goto(
      `${env.baseUrl}/${IMPORTED_PRODUCT_URL_KEY}${IMPORTED_PRODUCT_SUFFIX}`,
      { waitUntil: 'domcontentloaded' },
    );

    // The imported product resolves on the storefront...
    expect(response?.status(), `GET /${IMPORTED_PRODUCT_URL_KEY}${IMPORTED_PRODUCT_SUFFIX}`).toBeLessThan(400);

    // ...and its admin-managed name is rendered (the product page's <h1>).
    await expect(
      page.getByRole('heading', { name: IMPORTED_PRODUCT_NAME }).first(),
    ).toBeVisible();
  });
});
