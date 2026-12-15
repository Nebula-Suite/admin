import { test, expect } from '@playwright/test';
import { adminUrl, env } from '../support/env';
import { NebulaGridPage } from '../pages/NebulaGridPage';

/**
 * Server-side hardening regressions for the grid (fixes B1/B2/B3):
 *   B1 — filter on an undeclared column is ignored (no arbitrary-column filter)
 *   B2 — sort on an undeclared column is ignored (no arbitrary-column sort)
 *   B3 — pageSize is clamped (no memory-exhaustion DoS)
 *
 * The Nebula grid is server-rendered and filters/sorts via query params (no XHR),
 * so we tamper directly: hit the grid route with bogus params using the
 * authenticated session and assert the page still renders without a 5xx / SQL
 * error. This pins the CollectionProvider whitelist + pageSize clamp.
 */
test.describe('Grid request hardening', () => {
  const cases = [
    { name: 'B1 arbitrary filter', qs: 'filters[__nebula_bogus_col__]=x' },
    { name: 'B2 arbitrary sort', qs: 'sort=__nebula_bogus_col__&dir=desc' },
    { name: 'B3 unbounded pageSize', qs: 'pageSize=99999999' },
  ];

  for (const c of cases) {
    test(`${c.name}: grid still renders, no server error`, async ({ page }) => {
      const grid = new NebulaGridPage(page);
      const res = await page.goto(`${adminUrl(env.gridRoute)}?${c.qs}`, {
        waitUntil: 'domcontentloaded',
      });

      // No server error status.
      expect(res?.status() ?? 0, `${c.name}: HTTP ${res?.status()}`).toBeLessThan(500);

      // No leaked SQL / exception in the body.
      const body = await page.content();
      expect(body, `${c.name}: response leaked a SQL/exception error`).not.toMatch(
        /SQLSTATE|Exception #0|stack trace|Fatal error|You can specify either/i,
      );

      // The grid shell still renders (the request was handled, not fataled).
      await grid.expectLoaded();
    });
  }
});
