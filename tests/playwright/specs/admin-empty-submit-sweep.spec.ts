import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';
import { enumerateRoutes } from '../support/admin-routes';
import {
    createdIdFrom,
    documentWasReplaced,
    findSubmitControl,
    markDocument,
    snapshotOutcome,
    suppressWorkflowDrawer,
    type SubmitOutcome,
} from '../support/empty-submit';
import { waitForMessages } from '../support/admin-messages';

/**
 * Phase 4.1, first half: every CREATE screen is submitted empty and has to say something.
 *
 * WHY EMPTY, AND WHY CREATE SCREENS ONLY
 *
 * The plan's order of work, and it is the right one: an empty submit needs no fixture data,
 * creates nothing, and still answers the question. A screen that posts an empty required form and
 * returns in silence is broken, whichever layer the silence is in — a validator that never ran, a
 * save button with no handler, a controller that redirects back with nothing to say.
 *
 * Create screens ONLY, and that is a deliberate limit rather than an oversight. An empty submit on
 * an EDIT screen is an update, and on Stores > Configuration it would write empty values over live
 * config. The plan says "submit it" without saying which forms, and the difference between a
 * create form and an edit form is the difference between a probe and a mutation. Widening this to
 * edit and config screens needs a decision this suite cannot make for itself; it is written up in
 * the plan rather than guessed at here.
 *
 * WHAT IS EXCLUDED, AND WHY EACH ONE
 *
 *   * The money paths. Phase 4.2 is explicit that they are hand-verified by a person on purpose,
 *     and that a script claiming to have done them is worse than leaving them undone — it converts
 *     an honest gap into a false green. New Invoice, New Credit Memo and New Shipment are create
 *     screens by shape and are not touched here.
 *   * Screens whose form declares nothing required. An empty submit there would SUCCEED and leave
 *     a blank record in the install, which the plan forbids. They are reported by name rather than
 *     quietly dropped: a screen this suite cannot ask about is a coverage gap, not a pass.
 *
 * TRAP 4. Outcomes are read from the DOM, never from visible text. `toast.ts` adopts admin messages
 * into a toast and sets `display: none` on the container it took them from, so a visibility-based
 * assertion passes alone and fails under parallel load.
 *
 * That trap assumes the toast then SHOWS. It was checked by eye on `tax/rate/add` rather than
 * assumed: the `.messages` container is hidden with the text still in it, and a red toast reading
 * "One or more input exceptions have occurred." slides in at the top of the viewport. A merchant
 * does see something. If a screen ever ends up with the hidden container and NO toast, this oracle
 * would call it answered and be wrong; nothing here can see that difference, and saying so is
 * cheaper than someone assuming it can.
 *
 * `tax/rate/add` was that screen — the one create screen with no client-side validation, answering
 * only from the server. Fixed 2026-08-23; all 26 now mark their fields in the browser and none of
 * them depends on a message this suite cannot observe reliably.
 */

/**
 * Create screens that are money paths. Phase 4.2 owns them, a person runs them, and nothing here
 * may touch them. Matched as prefixes because the order id in the route varies per install.
 */
const MONEY_PATHS = [
    'sales/order_invoice/new',
    'sales/order_creditmemo/new',
    'admin/order_shipment/new',
    'sales/order_create',
];

/**
 * The ceiling, not a target: how many create screens answer an empty submit with silence.
 *
 * Measured 2026-08-23. A ratchet in the spirit of the others — it can shrink and must not grow.
 * Every entry is printed, so lowering it is a matter of reading the report rather than guessing.
 */
const SILENT_BASELINE = Number(process.env.EMPTY_SUBMIT_SILENT_BASELINE || 0);

/**
 * There is no named exception here any more, and the history is worth one paragraph.
 *
 * `tax/rate/add` was the one screen of the 26 with no client-side validation at all: it posted an
 * empty form, came back to the same URL, and answered with a toast naming no field. That made it
 * the only screen this sweep could not gate reliably, because a transient admin message was its
 * only oracle and trap 17 records six failed designs for observing one. It was briefly held to a
 * weaker oracle — that the form reached the server — with the exception named in this file.
 *
 * Fixed 2026-08-23 instead: the template opts into `data-nebula-legacy-validate`, the same seam
 * the three sales-document screens use, and core's renderer was already writing Nebula's
 * validation syntax onto those fields. It now marks four fields by name and never posts, exactly
 * like its 25 siblings, so the exception and its weaker gate are gone rather than left as
 * machinery nobody needs. If a screen ever needs that treatment again, this is what it looked
 * like: named in the file, printed in the report, and gated on something observable every time.
 */

test('every create screen answers an empty submit with something', async ({ page }) => {
    test.setTimeout(900_000);
    await suppressWorkflowDrawer(page);

    const { routes } = enumerateRoutes();
    const creates = routes
        .filter((r) => /\/(new|add)(\/|$)/.test(r.route))
        .filter((r) => !MONEY_PATHS.some((m) => r.route.startsWith(m)));

    const skippedMoney = routes.filter((r) => /\/(new|add)(\/|$)/.test(r.route))
        .filter((r) => MONEY_PATHS.some((m) => r.route.startsWith(m)));

    const outcomes: SubmitOutcome[] = [];
    const unreachable: string[] = [];
    const nothingRequired: string[] = [];

    for (const entry of creates) {
        // Probe with a request rather than a navigation, so a miss costs one round trip instead of
        // a full admin bootstrap (trap 5).
        let status = 0;
        try {
            status = (await page.request.get(adminUrl(entry.route), { maxRedirects: 0 })).status();
        } catch { /* fall through to the unreachable list */ }
        if (status !== 200) { unreachable.push(`${entry.route} (HTTP ${status || 'threw'})`); continue; }

        try {
            await page.goto(adminUrl(entry.route), { waitUntil: 'networkidle', timeout: 45_000 });
        } catch {
            unreachable.push(`${entry.route} (did not finish loading)`);
            continue;
        }

        const required = await page.evaluate(() => document.querySelectorAll(
            '[required], [data-validate*="required"], [aria-required="true"]',
        ).length);
        if (required === 0) {
            nothingRequired.push(entry.route);
            continue;
        }

        const clicked = await findSubmitControl(page);
        if (!clicked) {
            outcomes.push({
                route: entry.route, clicked: null, kind: 'no-control', urlChanged: false,
                createdId: null, roundTripped: false,
                detail: 'no visible, enabled Save-shaped control on the page',
            });
            continue;
        }

        // What the page says BEFORE anything is clicked. Without this the oracle cannot tell a
        // screen that answered from a screen that already had a message on it.
        const wasSaying = await snapshotOutcome(page);
        const before = page.url();
        // A mark on this document, so "did it post" can be asked without watching for a message.
        await markDocument(page);

        await page.locator('[data-nebula-submit-probe]').click({ timeout: 10_000 }).catch((error: Error) => {
            throw new Error(`${entry.route}: the Save click failed, so nothing was submitted.\n${error.message}`);
        });
        // Polling starts HERE, not after the page settles. `tax/rate/add` is the one screen that
        // answers from the server rather than in the browser, and its toast had come and gone by
        // the time `networkidle` resolved under a loaded suite — reported SILENT on a run where it
        // had answered.
        const saying = waitForMessages(page, 25_000);
        // Long enough for a client-side validator to paint and for a real POST to come back.
        await page.waitForLoadState('networkidle', { timeout: 20_000 }).catch(() => {});
        await page.waitForTimeout(600);

        const after = page.url();
        const urlChanged = after !== before;
        const roundTripped = await documentWasReplaced(page);
        const createdId = urlChanged ? createdIdFrom(after) : null;

        // Read the DOM, never the rendered text — trap 4 — and read it as a DIFFERENCE.
        const nowSaying = await snapshotOutcome(page);
        // Two sources, because a message can be gone from the DOM by now: whatever is still on the
        // page, plus everything the recorder saw arrive since the click.
        const newMessages = [
            ...nowSaying.messages.filter((m) => !wasSaying.messages.includes(m)),
            ...(await saying).filter((m) => !wasSaying.messages.includes(m)),
        ];
        const nativeInvalid = await page.evaluate(() => {
            // The browser's own constraint bubble leaves nothing in the DOM, so ask the form.
            const invalid = [...document.querySelectorAll<HTMLInputElement>('input, select, textarea')]
                .find((f) => typeof f.checkValidity === 'function' && !f.checkValidity());
            return invalid ? `${invalid.name || invalid.id}: ${invalid.validationMessage}` : null;
        });

        let kind: SubmitOutcome['kind'];
        let detail: string;
        if (nowSaying.fieldErrors > wasSaying.fieldErrors) {
            kind = 'field-error';
            detail = `${wasSaying.fieldErrors} -> ${nowSaying.fieldErrors} failed field(s)`;
        } else if (newMessages.length > 0) {
            kind = 'page-message';
            detail = newMessages[0].slice(0, 90);
        } else if (nativeInvalid) {
            kind = 'native-invalid';
            detail = nativeInvalid.slice(0, 90);
        } else if (urlChanged) {
            kind = 'navigated';
            detail = `-> ${after.replace(/^https?:\/\/[^/]+/, '')}`;
        } else {
            kind = 'SILENT';
            detail = `nothing changed. Field errors stayed at ${wasSaying.fieldErrors}, `
                + `messages at ${wasSaying.messages.length}, URL did not move, `
                + `${roundTripped ? 'but the form DID post' : 'and the form never posted'}`;
        }

        outcomes.push({ route: entry.route, clicked, kind, detail, urlChanged, createdId, roundTripped });
    }

    const silent = outcomes.filter((o) => o.kind === 'SILENT' || o.kind === 'no-control');
    const created = outcomes.filter((o) => o.createdId !== null);

    console.log('=== empty submit sweep ===');
    console.log(`create screens asked: ${outcomes.length}`);
    console.log(`answered: ${outcomes.length - silent.length}   SILENT: ${silent.length} (baseline ${SILENT_BASELINE})`);
    console.log(`not asked — money path, phase 4.2 owns these: ${skippedMoney.length}`);
    for (const m of skippedMoney) console.log(`  money     ${m.route}`);
    console.log(`not asked — the form declares nothing required, so an empty submit would create a record: ${nothingRequired.length}`);
    for (const n of nothingRequired) console.log(`  norequire ${n}`);
    console.log(`not asked — did not answer 200: ${unreachable.length}`);
    for (const u of unreachable) console.log(`  unreached ${u}`);
    for (const o of outcomes) {
        console.log(`  ${o.kind.padEnd(14)} ${o.route} [${o.clicked}] ${o.detail}`);
    }

    // A record created by an EMPTY form is both a defect and a mess left in the install. It is
    // reported before the silence count because somebody has to go and delete it.
    expect(
        created,
        `An empty form created a record. That is a screen with no required-field enforcement at `
        + `all, and the row is still in the database — delete it:\n`
        + created.map((c) => `${c.route} -> id ${c.createdId}`).join('\n'),
    ).toHaveLength(0);

    expect(
        silent.length,
        `Create screens that answered an empty submit with nothing. This is the signature of every `
        + `defect the silent-failures plan exists because of: it posts, it comes back, and it does `
        + `not say a word:\n${silent.map((s) => `${s.route} [${s.clicked}] ${s.detail}`).join('\n')}`,
    ).toBeLessThanOrEqual(SILENT_BASELINE);
});
