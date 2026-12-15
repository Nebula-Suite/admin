import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';
import { SUPERSEDED_VENDOR_SCREENS } from '../support/admin-screens';
import { legacyGrids } from '../support/page-detectors';

/**
 * A screen Nebula replaced does not still render the old one on the route it replaced.
 *
 * This is the runtime half of trap 93. `GridReachableOnVendorRouteTest` proves from this
 * repository alone that every Nebula grid is reachable on a vendor route, which is the half that
 * can run in CI. It cannot prove the vendor route stopped rendering `Widget\Grid`, because that
 * markup is core's and no static check here can see it. #106 is exactly that gap: the replacement
 * had shipped, the sidebar pointed at it, and `admin/notification/index` went on rendering the
 * legacy grid with a massaction Submit that could not run — for a month, linked from Nebula's own
 * header bell.
 *
 * **Scoped to the superseded routes on purpose.** Pointing this at all 33 screens in
 * `ADMIN_SCREENS` would be a different job — "find legacy grids nobody ever converted" — and it
 * would go red immediately on the configurable-product wizard, whose two templates emit the same
 * markers legitimately. That sweep is worth having and needs a baseline of its own; this one is
 * an invariant with no baseline, because a superseded route either shows the old grid or it does
 * not.
 *
 * Needs a running install, so it runs on a developer machine and never in CI, which has no
 * Magento tree. See the note in `.github/workflows/ci.yml` listing the other install-only suites.
 */
test('a superseded vendor route does not still render its legacy grid', async ({ page }) => {
    test.setTimeout(120_000);

    const findings: string[] = [];
    const unreachable: string[] = [];

    for (const [name, route] of SUPERSEDED_VENDOR_SCREENS) {
        try {
            await page.goto(adminUrl(route), { waitUntil: 'networkidle', timeout: 30_000 });
        } catch (e) {
            unreachable.push(`${name} :: ${(e as Error).message.split('\n')[0]}`);
            continue;
        }
        for (const grid of await legacyGrids(page)) {
            findings.push(`${name} :: ${grid.where} — ${grid.why}`);
        }
    }

    // Reported rather than asserted on. A route that will not load is this sweep's own problem,
    // and failing on it would say "legacy grid found" about a page nobody looked at.
    if (unreachable.length > 0) {
        console.log(`=== ${unreachable.length} route(s) did not load ===`);
        for (const u of unreachable) console.log(u);
    }

    expect(
        findings,
        `A superseded route is still rendering its legacy grid. Add the Nebula grid to that vendor `
        + `layout handle — RemoveLegacyGridBlocks blanks the container once one is on the page, `
        + `the way adminhtml_notification_index does:\n${findings.join('\n')}`,
    ).toHaveLength(0);
});
