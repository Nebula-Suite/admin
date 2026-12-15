import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';
import { ADMIN_SCREENS, routeReached } from '../support/admin-screens';
import { missingGlobals, type HandlerFinding } from '../support/page-detectors';

/**
 * Every inline handler on every swept screen, checked against the globals it names.
 *
 * The other half of the inert-button class. `check_inert_buttons.py` finds the handlers Nebula's
 * `widget/button.phtml` DROPS — those leave no attribute in the DOM and are invisible here by
 * construction. This spec finds the ones that survive into the page and call a global that Nebula
 * removed with RequireJS: `submitAndReloadArea`, `MediabrowserInstance`, `backup.backup`. The
 * button renders, the click throws a ReferenceError into the void, and the console of a page nobody
 * has clicked on stays clean.
 *
 * It reads two places, because core writes handlers two ways:
 *
 *   1. `on*` ATTRIBUTES, which is what a template writes directly.
 *   2. The `function eventListenerXXXX () { ... }` bodies `SecureHtmlRenderer` emits as an inline
 *      `<script>`. Every `Magento\Ui\Component\Control\Button` with an `on_click` goes through
 *      that path and has NO on* attribute at all, so reading attributes alone would sweep the
 *      admin, report zero, and mean nothing. Checking `element.onclick` is not an alternative:
 *      the property is always a function, and the missing global is inside its body.
 *
 * A ratchet, not a report. The baseline is a ceiling that may only fall.
 *
 * TRAP, paid for once already: do NOT try to skip handlers "inside an Alpine component". Nebula
 * puts `x-data` on `<body>`, so that test excludes the entire page and the detector reports zero.
 */

/**
 * The ceiling. Three, over the screens in `ADMIN_SCREENS`:
 *
 *   1. `submitAndReloadArea` — New Credit Memo's "Update Qty's", an `onclick` attribute. The one
 *      already recorded in the phase 4 notes of the RequireJS work.
 *   2. `submitAndReloadArea` — New Invoice's "Update Qty's", the SAME button on the sibling screen,
 *      rendered through `SecureHtmlRenderer` instead of as an attribute.
 *   3. `order.submit` — Create Order's Submit Order, `SecureHtmlRenderer`. The core declaration
 *      behind the button Nebula's own order-create template replaces.
 *
 * A previous scratch version of this detector reported ONE. It read `on*` attributes only, so it
 * saw 3 of the 4 original findings not at all. That is the whole argument for the `SecureHtmlRenderer` half above.
 *
 * Three is a small number and it is not the reassuring one. It is small because a DROPPED handler
 * leaves nothing behind to find: the static gate carries 141 of those.
 */
const MISSING_GLOBAL_BASELINE = Number(process.env.INLINE_HANDLER_BASELINE || 3);

test('no inline admin handler calls a global that does not exist', async ({ page }) => {
    test.setTimeout(600_000);

    const findings: (HandlerFinding & { screen: string })[] = [];
    const unreachable: string[] = [];

    for (const [screen, route] of ADMIN_SCREENS) {
        try {
            // `domcontentloaded`, NOT `networkidle`, and that is the detector's own requirement
            // rather than a concession. Both places core writes a handler are in the document:
            // an `on*` attribute, and the inline `<script>` `SecureHtmlRenderer` emits. Inline
            // scripts run during parsing, so every handler this spec can see exists by the time
            // DOMContentLoaded fires; nothing arriving later can add one.
            //
            // `networkidle` waits for 500ms of quiet on top of that, which on `admin/system_currency/`
            // under a loaded suite does not happen inside thirty seconds — the screen went into the
            // "could not be reached" list on two runs in seven and failed the sweep. An unreachable
            // screen is the most dangerous kind of report, so that assertion should stay strict;
            // the fix is to stop waiting for something this detector never needed.
            await page.goto(adminUrl(route), { waitUntil: 'domcontentloaded', timeout: 30_000 });
            // Best effort, and deliberately not fatal: it makes the page more settled when it is
            // cheap to be, and answers nothing when it is not.
            await page.waitForLoadState('networkidle', { timeout: 8_000 }).catch(() => {});
        } catch (e) {
            // Named, not swallowed. A screen the sweep could not reach is the most dangerous kind,
            // because the report looks complete without it.
            unreachable.push(`${screen} :: ${(e as Error).message.split('\n')[0]}`);
            continue;
        }

        // Reached the route, or merely reached a page? A missing entity redirects to the grid
        // and answers 200, so three screens here were scanning the order grid under other names
        // and counting it as coverage. Treated as unreachable, because that is what it is.
        if (!routeReached(route, page.url())) {
            unreachable.push(`${screen} :: redirected to ${page.url()}, so this screen never opened`);
            continue;
        }

        for (const hit of await missingGlobals(page)) {
            findings.push({ screen, ...hit });
        }
    }

    const unique = [...new Map(findings.map((f) => [`${f.chain}@@${f.where}`, f])).values()];

    console.log(
        `=== inline handlers naming a missing global: ${unique.length} `
        + `(baseline ${MISSING_GLOBAL_BASELINE}) over ${ADMIN_SCREENS.length - unreachable.length} `
        + `of ${ADMIN_SCREENS.length} screens ===`,
    );
    for (const f of unique) console.log(`${f.screen} :: ${f.where} :: ${f.chain} :: ${f.statement}`);
    for (const u of unreachable) console.log(`NOT REACHED ${u}`);

    expect(
        unreachable,
        `Screens the sweep could not load, so this run answers about less than it looks like:\n`
        + unreachable.join('\n'),
    ).toHaveLength(0);

    expect(
        unique.length,
        `An inline handler now names a global that does not exist. The button renders and the click `
        + `throws. Convert the handler, or lower the baseline deliberately — never raise it:\n`
        + unique.map((f) => `${f.screen} :: ${f.where} :: ${f.chain}`).join('\n'),
    ).toBeLessThanOrEqual(MISSING_GLOBAL_BASELINE);
});
