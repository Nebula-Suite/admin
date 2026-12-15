import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';
import { ADMIN_SCREENS, routeReached } from '../support/admin-screens';
import { DEAD_REQUIRE_TAG } from '../support/page-detectors';

/**
 * Every admin screen, swept for dead `require()` calls and uncaught errors.
 *
 * Nebula strips RequireJS admin wide, and `root.phtml` shims `window.require` so a third-party
 * module that expects it degrades instead of taking the page down. That shim used to swallow the
 * call in silence, and silence is what let three dead `require()` calls survive for months inside
 * our own templates: the variable manager, the newsletter preview and Currency Rates each shipped
 * a callback that was never invoked and nothing said a word. Phase 6 made the shim warn.
 *
 * This spec is the other half of that. The `no-requirejs` gate reads THIS repository, so it cannot
 * see core or third-party templates rendered inside a Nebula page, which is where every remaining
 * call now lives. Loading the pages is the only way to find them.
 *
 * Two assertions, and they do different jobs:
 *
 *   1. **No uncaught JS errors, anywhere.** This is the hard one and it must stay at zero. A dead
 *      `require()` is a silently missing feature; an uncaught error is a broken page.
 *   2. **No MORE dead `require()` calls than the recorded baseline.** A ratchet, in the spirit of
 *      the allowlist: the inventory can shrink and must not grow. When it shrinks, lower the
 *      number in the same commit, the way the allowlist baseline works.
 *
 * The inventory itself, with what each caller wants and why it is or is not worth converting, is
 * in docs-repo:nebula-admin/modernization/requirejs/legacy-embeds.md.
 */

/**
 * The ceiling, not a target. Measured 2026-08-22 across the screens below.
 *
 * It started at 20. Phase 6 removed three dead `<link src>` bootstraps (Magento_Backend
 * editor.js, Magento_Catalog edit-tree.js, PayPal_Braintree system.js), which took it to 18 and
 * cleared four screens outright. Phase 7 overrode `Magento_Backend::widget/form/container.phtml`,
 * the default template behind every `Widget\Form\Container`, which took it to 15.
 *
 * #327 removed the seven dead-require riders on the System Config `js` container (PayPal
 * solutions, config js.phtml, page-cache validation, url-rewrite confirm, catalog-search
 * comment, UPS carrier config, applicable_country) and, in the same change, added the two
 * explicit config sections below so those riders are measured on a deterministic screen
 * rather than the redirect-driven `system_config/` index. Net across the enlarged screen
 * list: 28 -> 10. The residual on each config screen is one `prototype` require inside
 * `Magento_Config::system/config/edit.phtml`, the config form's own template, which cannot
 * be removed by layout and belongs to #188's shim decision.
 *
 * #366 left the number alone, deliberately. Three screens (order view, invoice new, shipment
 * new) had been pointing at an order that does not exist, so they were silently scanning the
 * order GRID instead; the `routeReached` guard below now refuses that. Measured 2026-09-20
 * after repointing them at a real order: those three contribute ZERO dead require calls, both
 * as phantoms and as real screens, so this ceiling was never inflated by them. What they
 * inflated was the COVERAGE claim — "35 screens" counted the same grid three times.
 *
 * A trustworthy re-measure of the absolute number still has not happened, and the reason is
 * worth keeping: the only install carrying the order fixtures runs code well behind
 * origin/main, and reports 28 there, while the install running current code has almost no
 * orders. Neither number describes origin/main. Re-measure on an install that runs the code
 * under test AND has the fixture data, and lower this in that commit.
 */
const DEAD_REQUIRE_BASELINE = Number(process.env.LEGACY_REQUIRE_BASELINE || 6);

const PAGES = ADMIN_SCREENS;

test('no admin screen throws, and the dead require() inventory does not grow', async ({ page }) => {
    test.setTimeout(600_000);
    const warns: string[] = [];
    const errs: string[] = [];
    let current = '';

    page.on('console', (m) => {
        if (m.type() === 'warning' && m.text().includes(DEAD_REQUIRE_TAG)) {
            const loc = m.location();
            warns.push(`${current} :: ${m.text()} @@ ${loc.url}:${loc.lineNumber}`);
        }
    });
    page.on('pageerror', (e) => errs.push(`${current} :: ${e.message}`));

    // A screen that never rendered emits no warning and throws no error, so it passes both
    // assertions below while measuring nothing. Bouncing to the login, Magento's own 404 and an
    // empty body all look identical to a clean page from the console's point of view. Checked
    // here rather than trusted: on 2026-09-18 the sweep reported 0 dead calls on a fresh install
    // and the only way to tell that apart from 35 screens that did not load was to ask each page
    // separately.
    const notRendered: string[] = [];

    for (const [name, route] of PAGES) {
        current = name;
        let status = 0;
        try {
            const response = await page.goto(adminUrl(route), { waitUntil: 'networkidle', timeout: 30_000 });
            status = response?.status() ?? 0;
        } catch (e) {
            errs.push(`${name} :: NAVIGATION ${(e as Error).message.split('\n')[0]}`);
            continue;
        }

        // STATUS, not body text. Magento's admin noroute renders the whole shell — menu, header,
        // footer — and answers 404 while doing it, so a body-text check reads it as a normal page.
        // Measured 2026-09-18 against `no/such/route/`: 404 with 200 characters of ordinary admin
        // chrome in the body. A text assertion written first passed that negative control, which
        // is the only reason this line says `status` instead.
        if (status >= 400) {
            notRendered.push(`${name} :: HTTP ${status}, so the route or its fixture data is gone`);
            continue;
        }

        // AND the page it landed on is the page it asked for. A missing entity redirects to the
        // grid with 200, so the status check above passes while the screen under test was never
        // opened; three entries in ADMIN_SCREENS did exactly that until 2026-09-20.
        if (!routeReached(route, page.url())) {
            notRendered.push(`${name} :: redirected to ${page.url()}, so this screen never opened`);
            continue;
        }

        const body = await page.evaluate(() => document.body.innerText.slice(0, 400)).catch(() => '');
        if (/Welcome, please sign in/i.test(body) || /auth\/login/.test(page.url())) {
            notRendered.push(`${name} :: bounced to the login`);
        } else if (body.trim().length < 40) {
            notRendered.push(`${name} :: empty body`);
        }
    }

    const dead = [...new Set(warns)];

    console.log(`=== dead require() calls: ${dead.length} (baseline ${DEAD_REQUIRE_BASELINE}) ===`);
    for (const w of dead) console.log(w.replace(/\s+/g, ' '));

    // Before either assertion: a sweep that did not load its screens has no finding to report,
    // and a zero from it is the most convincing wrong answer this suite can produce.
    expect(
        notRendered,
        `Screens that never rendered, so they measured nothing:\n${notRendered.join('\n')}`,
    ).toHaveLength(0);

    // Errors first: a broken page matters more than a missing feature, and reporting it second
    // would bury it under eighteen lines of inventory.
    expect(errs, `Uncaught JS errors in the admin:\n${[...new Set(errs)].join('\n')}`).toHaveLength(0);

    expect(
        dead.length,
        `The dead require() inventory grew. New callers must be converted or the baseline lowered `
        + `deliberately, never raised:\n${dead.join('\n')}`,
    ).toBeLessThanOrEqual(DEAD_REQUIRE_BASELINE);
});
