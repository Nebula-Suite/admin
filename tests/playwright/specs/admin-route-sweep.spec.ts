import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';
import { enumerateRoutes, type Route } from '../support/admin-routes';
import {
    missingGlobals,
    inertMageInitButtons,
    inertShimCallers,
    droppedHandlerButtons,
    DEAD_REQUIRE_TAG,
} from '../support/page-detectors';

/**
 * Every admin route the tree can name, loaded, with all three silent-failure detectors on it.
 *
 * WHY THIS EXISTS SEPARATELY FROM THE 33-SCREEN SWEEPS
 *
 * `admin-legacy-require-sweep` and `admin-inline-handler-sweep` ask about 33 curated screens and
 * hold tight ratchets on them: 15 dead `require()` calls, 4 inline handlers naming a missing
 * global. Those are the numbers the zero-RequireJS work is trustworthy on, and they are small
 * enough that one new hit is visible.
 *
 * This spec asks a different question — how much of the admin has been looked at at all — and its
 * numbers are necessarily bigger and coarser. Both ratchets are worth having, and folding them
 * together would replace a number where a regression is obvious with one where it is not.
 *
 * WHAT IT ASSERTS PER ROUTE
 *
 *   1. It loads. Reachability is probed with a HEAD-weight GET before any navigation, per the
 *      trap the RequireJS work paid for: navigating to guess costs a full admin bootstrap each.
 *   2. No uncaught JS error. This is the hard one and it stays at zero.
 *   3. No new dead `require()` calls. Ratchet.
 *   4. No new inline handler naming a global that does not exist. Ratchet.
 *   5. No new `data-mage-init` button event with nobody reading it. Ratchet, and the runtime half
 *      of what `check_inert_buttons.py` measures statically.
 *
 * WHAT IT CANNOT ASSERT, AND SAYING SO IS THE POINT
 *
 * A core `onclick` that `widget/button.phtml` DROPS leaves no attribute in the DOM. It is
 * unreachable from here by construction, on every one of these routes, and the static gate is the
 * only thing that can see it. A green run of this spec means "these routes render without
 * complaining", never "these routes work" — proving an action is phase 4.
 *
 * And routes are not screens. The enumerator can only name what the tree declares: menu entries,
 * definition URLs, and the curated list. Anything reachable only from a button on another screen,
 * or needing a record id nobody wrote down, is not in here. `notReached` below is the honest
 * half of the report and is asserted on, because a route the sweep skips is the most dangerous
 * kind: the summary looks complete without it.
 */

/**
 * Ceilings, not targets. Measured 2026-08-22: 133 routes enumerated, 129 swept, 4 explained.
 *
 * That is 129 of the 236 screens Nebula claims, against 33 before. It is not 236 and it will not
 * become 236 from here: the rest are reachable only from a button on another screen or need a
 * record id nobody has written down, and the honest way to reach those is phase 4, by driving the
 * screens rather than by listing them.
 *
 * The numbers are larger than the 33-screen sweeps' 15 and 4 because the population is larger, and
 * they are NOT comparable to them. Worth noting what did not move: adding the whole Reports
 * section, review moderation and the search term report changed neither count, so those screens
 * are clean.
 */
const DEAD_REQUIRE_BASELINE = Number(process.env.ROUTE_SWEEP_REQUIRE_BASELINE || 11);
const MISSING_GLOBAL_BASELINE = Number(process.env.ROUTE_SWEEP_HANDLER_BASELINE || 4);

/**
 * Zero, and worth saying why that is the interesting number.
 *
 * `check_inert_buttons.py` counts 16 core buttons that render a `data-mage-init` event through a
 * template Nebula does not override, and reasons that every one of them is on a screen Nebula
 * replaces. That reasoning is read off definitions on disk. This is the same claim asked of a
 * browser across 105 routes, and it agrees: not one such attribute reaches a page. First time the
 * static and runtime halves have checked each other on this class.
 */
const INERT_BUTTON_BASELINE = Number(process.env.ROUTE_SWEEP_BUTTON_BASELINE || 0);

/**
 * Also zero, for a different reason, and installed while it is.
 *
 * `root.phtml` stubs `toggleValueElements`, `Fieldset` and `fireEvent` so a page that still calls
 * them degrades instead of throwing. Phase 3.1 made each stub say what it swallowed — useful with
 * a console open, useless to a sweep, because every one of those calls is reached by a click and
 * this sweep clicks nothing. So the sweep counts the calls sitting in the markup instead.
 *
 * The reason it is worth a ratchet at zero rather than nothing at all: a stub is INVISIBLE to
 * `missingGlobals`. That detector asks whether the name resolves to a function on `window`, and a
 * stub is what makes it resolve. Every call in this class is a feature that is absent, reported
 * clean by the one runtime detector that looks at handlers. Nothing else can see it.
 */
const INERT_SHIM_BASELINE = Number(process.env.ROUTE_SWEEP_SHIM_BASELINE || 0);

/**
 * Six, and this is the first number anybody has for this class from a browser.
 *
 * Phase 2 recorded that a core `onclick` dropped by `widget/button.phtml` "leaves nothing in the
 * DOM and is unreachable from a browser on every one of these 129 routes", and that the static
 * gate was the only thing that could see it. Phase 3.2 made the template leave a mark where the
 * handler used to be, so it is reachable now.
 *
 * `check_inert_buttons.py` counts 134 declared sites from files on disk, and exactly one of its
 * 93 files records having been opened in a browser — the rest are "believed replaced". FIVE of
 * the 134 reach the DOM on this install. Both numbers are worth keeping and they answer different
 * questions: the gate says what is declared, this says what a merchant can click — which is why
 * the static 134 did not move when this fell from six to five: core still DECLARES the Email
 * Templates handler on disk, it just no longer renders.
 *
 * ELEVEN ARE IN THE SERVED HTML AND ONLY SIX REACH THE DOM. Order view serves two copies of
 * core's toolbar (PayPal's and in-store-pickup's `Widget\Form\Container`s) and something strips
 * roughly half of `#container` before Alpine settles — `document.getElementById('order_edit')` is
 * null on a page whose source contains it. That is why this detector runs in the page and not
 * over `page.content()`: HTML that never becomes DOM cannot be clicked, and counting it would
 * report five defects that do not exist. What removes it was not chased down.
 *
 * THE SIXTH WAS A DEFECT AND IS FIXED, which is why this baseline is five. Email Templates
 * rendered core's toolbar Add New Template right next to Nebula's own: two buttons with the same
 * label, the core one inert, and core's legacy `systemEmailTemplateGrid` under it. Verified
 * 2026-08-22 by clicking both. The cause was in `adminhtml_email_template_index.xml`, whose
 * `referenceBlock remove` named `admin.system.email.template` — a name nothing in the estate
 * declares, so it removed nothing and reported nothing. Fixed 2026-08-23 to name core's
 * `adminhtml.system.email.template.container`, and this ratchet measured 6 -> 5 on the next run,
 * which is how a fix to that class is supposed to show up here.
 *
 * The remaining five are correctly dead: Nebula owns those screens' toolbars. A GRID page has only a hand-typed
 * layout removal to rely on, which makes this whole class silent.
 *
 * ONE MORE APPEARS ON `sales/order_create/index/` WHEN THE ADMIN SESSION ALREADY HOLDS A QUOTE:
 * the sidebar's Update Changes (`order.sidebarApplyChanges()`) is in the DOM but hidden. It is
 * absent from a fresh session, which is what CI has and what this was measured against. If this
 * ratchet goes red by exactly one on that route alone, it is the session, not a regression — the
 * same shape as `admin/order_shipment/new` being data-dependent above.
 */
const DROPPED_HANDLER_BASELINE = Number(process.env.ROUTE_SWEEP_DROPPED_BASELINE || 5);

/**
 * Routes that are expected not to answer 200 on any install, with the reason.
 *
 * Keep this SHORT and keep every entry a statement about the route rather than about this
 * install. Anything that lands here because "it does not work on my machine" turns the honest
 * `notReached` assertion into a place to hide failures, which is the whole failure mode this
 * plan exists to fight.
 */
const EXPECTED_UNREACHABLE: [RegExp, string][] = [
    [/^admin\/order_shipment\/new\//, 'data-dependent: redirects to the order once that order has been shipped, which the sales spec does on purpose'],
    [/^catalog\/product_action_attribute\/edit\//, 'mass-action target: core redirects to the product grid unless a grid selection is posted with it'],
];

function expectedUnreachable(route: string): string | null {
    for (const [pattern, reason] of EXPECTED_UNREACHABLE) {
        if (pattern.test(route)) return reason;
    }
    return null;
}

type Unreached = { route: string; source: string; from: string; why: string; excuse: string | null };

test('every enumerable admin route loads, and the silent-failure inventories do not grow', async ({ page }) => {
    test.setTimeout(1_800_000);

    const { routes, dropped, root } = enumerateRoutes();

    test.skip(
        root === null,
        'no Magento install around this checkout, so there are no modules to enumerate routes from',
    );

    const origin = new URL(adminUrl('')).origin;
    const notReached: Unreached[] = [];
    const reachable: Route[] = [];

    // Probe first. `maxRedirects: 0` because a redirect to the dashboard is the admin's way of
    // saying no, and following it would report a 200 for a route that does not exist.
    for (const entry of routes) {
        let why: string | null = null;
        let offSite: string | null = null;
        try {
            const response = await page.request.get(adminUrl(entry.route), { maxRedirects: 0 });
            if (response.status() === 200) {
                reachable.push(entry);
                continue;
            }
            const location = response.headers()['location'] || '';
            why = `HTTP ${response.status()}${location ? ` -> ${location}` : ''}`;

            // A redirect that leaves this install is a menu entry pointing at somebody else's
            // website — `analytics/reports/show` goes to Adobe's docs, `analytics/biessentials/
            // signup` to an RJMetrics signup. There is no admin page behind either, so there is
            // nothing for this sweep to load. Recognised by where it points rather than by name,
            // because naming them one at a time turns an allowlist into a place to put anything
            // inconvenient.
            if (location && !location.startsWith(origin)) {
                offSite = `redirects off this install, to ${new URL(location).origin}; there is no admin page behind it`;
            }
        } catch (e) {
            why = `probe threw: ${(e as Error).message.split('\n')[0]}`;
        }

        const excuse = offSite
            ?? (entry.dependsOnConfig
                ? `its menu entry depends on ${entry.dependsOnConfig}, which is off on this install`
                : expectedUnreachable(entry.route));

        notReached.push({ ...entry, why, excuse });
    }

    const warns = new Set<string>();
    const errs = new Set<string>();
    const navFailures = new Set<string>();
    const externalErrs = new Set<string>();
    const handlers = new Set<string>();
    const buttons = new Set<string>();
    const shims = new Set<string>();
    const droppedHandlers = new Set<string>();
    let current = '';

    page.on('console', (m) => {
        if (m.type() === 'warning' && m.text().includes(DEAD_REQUIRE_TAG)) {
            warns.add(`${current} :: ${m.text().replace(/\s+/g, ' ').slice(0, 160)}`);
        }
    });
    // An error thrown inside a script served by somebody else's origin is not this tree's code and
    // cannot be fixed from this tree. `paymentservicesdashboard/dashboard/` throws one on every
    // load: PayPal's hosted `partner.js`, injected by the Payment Services SPA, reads `.href` off
    // an onboarding anchor that page has never had — the page is a bare `<div id="root">` and
    // Nebula overrides nothing on it.
    //
    // Those are REPORTED and not gated, so the same-origin assertion below can stay at exactly
    // zero and mean it. Gating on them would make this suite go red when a third party ships, and
    // a suite that goes red for reasons nobody here can act on is a suite people stop reading.
    page.on('pageerror', (e) => {
        const frame = (e.stack || '').match(/https?:\/\/[^\s)]+/)?.[0] || '';
        const line = `${current} :: ${e.message.split('\n')[0]}`;
        if (frame && !frame.startsWith(origin)) {
            externalErrs.add(`${line} @@ ${new URL(frame).origin}`);
        } else {
            errs.add(line);
        }
    });

    for (const entry of reachable) {
        current = entry.route;
        try {
            await page.goto(adminUrl(entry.route), { waitUntil: 'networkidle', timeout: 30_000 });
        } catch (e) {
            // A page that would not load is gated with the JS errors, because both mean the same
            // thing to a merchant, but it is NOT one and must not be reported as one. Three
            // `networkidle` timeouts on the heavy sales screens once read as "uncaught JS errors
            // from this install's own code" — three broken pages that were in fact three slow
            // ones, under load from a gate run in the same minute. Trap 14 in a new costume: the
            // message has to say which question went unanswered.
            navFailures.add(`${current} :: ${(e as Error).message.split('\n')[0]}`);
            continue;
        }
        for (const hit of await missingGlobals(page)) {
            handlers.add(`${entry.route} :: ${hit.where} :: ${hit.chain}`);
        }
        for (const hit of await inertMageInitButtons(page)) {
            buttons.add(`${entry.route} :: ${hit.where} :: ${hit.event}`);
        }
        for (const hit of await inertShimCallers(page)) {
            shims.add(`${entry.route} :: ${hit.where} :: ${hit.statement}`);
        }
        for (const hit of await droppedHandlerButtons(page)) {
            droppedHandlers.add(`${entry.route} :: ${hit.where} :: ${hit.kind}=${hit.detail}`);
        }
    }

    const swept = reachable.length;
    const total = routes.length;

    console.log(`=== admin route sweep ===`);
    console.log(`routes enumerated: ${total} (${routes.filter((r) => r.source === 'menu').length} menu, `
        + `${routes.filter((r) => r.source === 'definition').length} definition, `
        + `${routes.filter((r) => r.source === 'curated').length} curated)`);
    console.log(`swept: ${swept}   not reached: ${notReached.length}   did not finish loading: ${navFailures.size}`);
    console.log(`uncaught errors from third-party origins (reported, not gated): ${externalErrs.size}`);
    console.log(`dropped before probing (not a read-only action): ${dropped.length}`);
    // Listed, not just counted. These are declared routes this sweep will never look at, and a
    // count on its own is the kind of silent cap that makes a report read as complete.
    for (const d of dropped) console.log(`  not swept  ${d}`);
    console.log(`dead require(): ${warns.size} (baseline ${DEAD_REQUIRE_BASELINE})`);
    console.log(`handlers naming a missing global: ${handlers.size} (baseline ${MISSING_GLOBAL_BASELINE})`);
    console.log(`inert data-mage-init buttons: ${buttons.size} (baseline ${INERT_BUTTON_BASELINE})`);
    console.log(`calls into a no-op shim: ${shims.size} (baseline ${INERT_SHIM_BASELINE})`);
    console.log(`buttons whose handler the template dropped: ${droppedHandlers.size} `
        + `(baseline ${DROPPED_HANDLER_BASELINE})`);
    for (const w of warns) console.log(`  require   ${w}`);
    for (const h of handlers) console.log(`  handler   ${h}`);
    for (const b of buttons) console.log(`  button    ${b}`);
    for (const s of shims) console.log(`  shim      ${s}`);
    for (const d of droppedHandlers) console.log(`  dropped   ${d}`);
    for (const e of externalErrs) console.log(`  external  ${e}`);
    for (const n of notReached) {
        console.log(`  NOT REACHED ${n.route} [${n.source}] ${n.why}${n.excuse ? ` — ${n.excuse}` : ''}`);
    }

    // Errors first: a broken page matters more than a missing feature, and reporting it after
    // three inventories would bury it.
    expect(
        navFailures.size,
        `Routes that did not finish loading. Under a parallel gate run these are usually slow `
        + `rather than broken — re-run this spec on its own before reading them as a defect `
        + `(trap 14):\n${[...navFailures].join('\n')}`,
    ).toBe(0);

    expect(errs.size, `Uncaught JS errors from this install's own code:\n${[...errs].join('\n')}`).toBe(0);

    // Then coverage, before the inventories, because an inventory measured over fewer routes than
    // last time is a smaller number that reads as an improvement.
    const unexplained = notReached.filter((n) => !n.excuse);
    expect(
        unexplained,
        `Routes the sweep could not reach and cannot explain. Each one needs a reason here or a `
        + `fix, because the summary above looks complete without them:\n`
        + unexplained.map((n) => `${n.route} [${n.source}, ${n.from}] ${n.why}`).join('\n'),
    ).toHaveLength(0);

    expect(
        warns.size,
        `The dead require() inventory grew across the full route set:\n${[...warns].join('\n')}`,
    ).toBeLessThanOrEqual(DEAD_REQUIRE_BASELINE);

    expect(
        handlers.size,
        `A handler now names a global that does not exist:\n${[...handlers].join('\n')}`,
    ).toBeLessThanOrEqual(MISSING_GLOBAL_BASELINE);

    expect(
        buttons.size,
        `A core button now carries a data-mage-init nothing reads:\n${[...buttons].join('\n')}`,
    ).toBeLessThanOrEqual(INERT_BUTTON_BASELINE);

    expect(
        shims.size,
        `Markup now calls a global root.phtml only stubs, so the feature behind it is absent and `
        + `nothing else in this suite can see that — a stub is exactly what makes missingGlobals `
        + `report the call as fine:\n${[...shims].join('\n')}`,
    ).toBeLessThanOrEqual(INERT_SHIM_BASELINE);

    expect(
        droppedHandlers.size,
        `A core button now reaches a page with its handler discarded by widget/button.phtml. This `
        + `is the class the static gate has 134 of and a browser could not see until 3.2 — a `
        + `button that renders, looks right and does nothing:\n${[...droppedHandlers].join('\n')}`,
    ).toBeLessThanOrEqual(DROPPED_HANDLER_BASELINE);
});
