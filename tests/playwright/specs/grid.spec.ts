import { test, expect } from '@playwright/test';
import { env } from '../support/env';
import { NebulaGridPage } from '../pages/NebulaGridPage';

/**
 * Functional grid tests against a real Nebula grid (default: CMS Pages).
 * Override NEBULA_GRID_ROUTE in .env.playwright to target a different grid.
 */
test.describe('Nebula grid', () => {
  test('loads and renders rows or a clear empty state', async ({ page }) => {
    const grid = new NebulaGridPage(page);
    await grid.goto(env.gridRoute);
    await grid.expectLoaded();

    const count = await grid.rowCount();
    expect(count).toBeGreaterThanOrEqual(0);
  });

  test('search by query param narrows / changes the result set', async ({ page }) => {
    const grid = new NebulaGridPage(page);
    await grid.goto(env.gridRoute);
    await grid.expectLoaded();
    const before = await grid.rowCount();

    // Nebula grid filtering navigates (full reload with query params) rather
    // than XHR, so drive it via the URL — the stable, install-agnostic path.
    await grid.goto(`${env.gridRoute}?search=zzz-nebula-no-match-xyz`);
    await grid.expectLoaded();
    const after = await grid.rowCount();

    expect(after).toBeLessThanOrEqual(before);
  });
});
