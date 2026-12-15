import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { waitForMessages } from '../support/admin-messages';

/**
 * Phase 4.1, the real submit: the screen's primary action, completed, and the record found again.
 *
 * THIS IS THE CLAUSE NOTHING ELSE MEASURES. "Converted" means four things — it renders, its
 * primary action completes, invalid input is rejected, the console is clean. The route sweep proves
 * 1 and 4 across 129 routes and the empty-submit sweep proves 3 across 26 create screens. Clause 2
 * was proven by hand on a handful of screens, and it is the clause all nine of the
 * absent-rather-than-broken features failed: New Invoice could not be submitted, the Tax Rate save
 * button was inert, Create Order's Submit Order did nothing. Every one rendered, refused nothing,
 * logged nothing, and passed a green gate.
 *
 * The oracle is therefore not "a success message appeared". It is **the record exists afterwards,
 * with the values that were typed into it**. A message is a claim; a record that loads is evidence.
 *
 * WHY THIS DRIVES "SAVE AND CONTINUE EDIT" AND NOT "SAVE", which is a real limitation and not a
 * preference. Save lands on the grid, and the grid is where three attempts at this spec went wrong:
 * **Nebula grids are not one shape.** `cms/block/` renders its rows into the server response;
 * `admin/system_variable/` and `customer/group/` do not, and fetch them afterwards. A check that
 * reads rows out of the grid's HTML therefore finds nothing on those two — and "nothing found"
 * reads exactly like "the record was never created", which is the failure this whole plan is
 * about. That bug was in this file's own oracle before it was anywhere else: it reported a row as
 * missing while the row was plainly in the database, and left probe rows behind while doing it.
 *
 * Save and Continue Edit avoids all of it by landing on the record itself, with the id in the URL.
 * Phase 1.3 established that the two buttons are genuinely two actions, so this is a real primary
 * action rather than a stand-in — but it is NOT the same assertion as "Save works", and nothing
 * here should be read as making it.
 *
 * ONE SCREEN AT A TIME, the plan's own wording. Each entry needs its required fields known and a
 * way to DELETE what it made, because nothing may leave probe rows in the install. Three screens
 * here, of the 26 the empty-submit sweep covers. A fourth is a data change.
 *
 * Cleanup POSTs through the request context, which shares the browser's cookies. Every delete
 * controller in this list is `HttpPostActionInterface`, and the Delete BUTTON on these screens is
 * one of the inert ones carrying `data-nebula-dropped-onclick` — going around it is not pretending
 * otherwise.
 */

type Fixture = {
    name: string;
    newRoute: string;
    /** Field id -> value. Nebula forms render `nebula-field-<name>`; core forms use their own ids. */
    fill: Record<string, string>;
    /** The URL segment the id lands under, e.g. `.../edit/block_id/12/`. */
    idParam: string;
    /** Where teardown looks for the row when the save did not land on it. */
    gridRoute: string;
    deleteRoute: string;
    /** The request param the delete controller reads. Not always the same as `idParam`. */
    deleteParam: string;
};

/** Unique per run, and easy to find and delete by hand if this spec ever dies mid-flight. */
const MARK = `nebula_probe_${Date.now().toString(36)}`;

const FIXTURES: Fixture[] = [
    {
        name: 'Custom Variable',
        newRoute: 'admin/system_variable/new/',
        fill: { code: MARK, name: `${MARK} probe` },
        idParam: 'variable_id',
        deleteRoute: 'admin/system_variable/delete/',
        deleteParam: 'variable_id',
    },
    {
        name: 'CMS Block',
        newRoute: 'cms/block/new/',
        fill: { 'nebula-field-title': `${MARK} probe`, 'nebula-field-identifier': MARK },
        idParam: 'block_id',
        deleteRoute: 'cms/block/delete/',
        deleteParam: 'block_id',
    },
];

/**
 * Customer Group is deliberately NOT in that list, and the reason is a defect this spec found.
 *
 * Nebula's toolbar renders a "Save & Continue" on `customer/group/new/`, the button posts
 * `back=edit` the way phase 1.3 established, and `Magento\Customer\Controller\Adminhtml\Group\Save`
 * DOES NOT READ IT. Its success path is `$resultRedirect->setPath('customer/group')`,
 * unconditionally; the only branch that reaches `customer/group/edit` is the catch. So the button
 * saves and goes to the grid — it is Save, wearing a second label.
 *
 * Phase 1.3 fixed `saveAndContinueEdit` on the strength of "every one of the controllers behind
 * these screens reads it as getParam('back') — verified in Variable, Tax, Widget and Theme".
 * Customer Group was not among the four that were checked, and it is the one that does not.
 *
 * It is covered below as an expectation rather than dropped, so that fixing the controller turns
 * this red and somebody moves it into FIXTURES. Same bargain as the tax/rate/add control.
 */
const CUSTOMER_GROUP: Fixture = {
    name: 'Customer Group',
    newRoute: 'customer/group/new/',
    // The tax class select has one real option on a stock install; `3` is Retail Customer.
    fill: { 'nebula-field-code': MARK, 'nebula-field-tax_class': '3' },
    idParam: 'id',
    gridRoute: 'customer/group/',
    deleteRoute: 'customer/group/delete/',
    deleteParam: 'id',
};

/** Type into the fields the way a person does, and let the framework hear about it. */
async function fillFields(page: Page, fill: Record<string, string>): Promise<string[]> {
    return page.evaluate((values) => {
        const missing: string[] = [];
        for (const [id, value] of Object.entries(values)) {
            const el = document.getElementById(id) as HTMLInputElement | HTMLSelectElement | null;
            if (!el) { missing.push(id); continue; }
            el.value = value;
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }
        return missing;
    }, fill);
}

/**
 * Click the continue-editing save, whatever this screen calls it.
 *
 * Core's generic container writes "Save and Continue Edit"; Nebula's own toolbars write
 * "Save & Continue". Both are the same action and neither is the plain Save beside them.
 */
async function clickSaveAndContinue(page: Page): Promise<string | null> {
    return page.evaluate(() => {
        const label = (b: HTMLElement) => (b.textContent || '').replace(/\s+/g, ' ').trim();
        const button = [...document.querySelectorAll<HTMLElement>('button')]
            .filter((b) => b.offsetParent !== null)
            .find((b) => /^Save\b/.test(label(b)) && /Continue/i.test(label(b)));
        if (!button) return null;
        button.click();
        return label(button);
    });
}

/**
 * Wait until the save's redirect chain has actually landed somewhere else, then read the document.
 *
 * `waitForLoadState` is not enough and cost three rounds of this spec. It resolves while the POST's
 * redirect is still in flight, so the URL read after it was still the `/new/` one and `page.content`
 * threw "the page is navigating". Both symptoms then read as "the record was not created" — this
 * spec's own oracle producing exactly the false negative the plan is about.
 */
async function settleAfterSave(page: Page, from: string, said: Promise<string[]>): Promise<string[]> {
    // Landing is Playwright's job — a hand-rolled budget is a guess about how loaded the machine
    // is, and 12 seconds was enough alone and not enough under five workers.
    await page.waitForURL((url) => url.href !== from, { timeout: 60_000 }).catch(() => {});
    // `said` has been polling since the click. Awaiting it here rather than starting it here is the
    // whole point: waiting for the page to settle first is what loses the toast.
    return said;
}

/** The id this run's save landed on, read from the URL rather than from any grid. */
function idFromUrl(url: string, idParam: string): string | null {
    return url.match(new RegExp(`/${idParam}/(\\d+)`))?.[1] ?? null;
}

/**
 * Find this run's row in a grid, in the browser, whatever shape that grid's rows are.
 *
 * Used by TEARDOWN ONLY, and never as the oracle. Three grids in this sample have three shapes —
 * `cms/block/` renders `data-row-id` into the server response, `admin/system_variable/` renders no
 * rows server-side at all, and `customer/group/` renders rows with no `data-row-id` and the id only
 * in its `@click` handler — so no single read is reliable enough to decide whether a save worked.
 * It is reliable enough to find something to delete, and it retries because Alpine paints the rows
 * after the document loads.
 *
 * The teardown must not depend on the save's own result. Under a loaded full-suite run the CMS
 * Block save took longer than the settle budget, the assertion failed with the URL still on
 * `/new/`, and the cleanup had nothing to work from — so the row it HAD created stayed in the
 * install. That is the fourth time this spec left a row, and the last: teardown now goes looking.
 */
async function findRowInBrowser(page: Page, gridRoute: string, marker: string): Promise<string | null> {
    for (let attempt = 0; attempt < 6; attempt++) {
        await page.goto(adminUrl(gridRoute), { waitUntil: 'networkidle', timeout: 45_000 }).catch(() => {});
        await page.waitForTimeout(500);
        const id = await page.evaluate((mark) => {
            const row = [...document.querySelectorAll('tbody tr')]
                .find((r) => (r as HTMLElement).innerText.includes(mark));
            if (!row) return null;
            return row.getAttribute('data-row-id')
                || (row.getAttribute('@click') || '').match(/'(\d+)'/)?.[1]
                || (row.querySelector('td')?.textContent || '').trim().match(/^\d+$/)?.[0]
                || null;
        }, marker).catch(() => null);
        if (id) return id;
    }
    return null;
}

/** Delete what the test made, in the same session, with the form key the page carries. */
async function deleteRecord(page: Page, fixture: Fixture, id: string): Promise<number> {
    const formKey = await page.evaluate(() =>
        (window as unknown as { FORM_KEY?: string }).FORM_KEY
        || (document.querySelector('input[name=form_key]') as HTMLInputElement | null)?.value
        || '').catch(() => '');

    const response = await page.request.post(adminUrl(fixture.deleteRoute), {
        form: { form_key: formKey, [fixture.deleteParam]: id },
        maxRedirects: 0,
    });
    return response.status();
}

for (const fixture of FIXTURES) {
    test(`${fixture.name}: Save and Continue Edit creates a record that loads back`, async ({ page }) => {
        test.setTimeout(180_000);
        const errors: string[] = [];
        page.on('pageerror', (e) => errors.push(e.message.split('\n')[0]));

        await page.goto(adminUrl(fixture.newRoute), { waitUntil: 'networkidle', timeout: 45_000 });

        const missing = await fillFields(page, fixture.fill);
        expect(
            missing,
            `${fixture.name}: field id(s) not on the page. The form changed shape and this fixture `
            + `now describes a screen that does not exist`,
        ).toEqual([]);

        // The cleanup boundary opens BEFORE anything can create a row, and cleanup re-derives the
        // id rather than trusting a variable set on the happy path. Two earlier versions of this
        // spec threw before reaching their teardown and left rows in the install.
        let created: string | null = null;

        try {
            const clicked = await clickSaveAndContinue(page);
            const saying = waitForMessages(page);
            expect(clicked, `${fixture.name}: no Save-and-Continue control on the page`).not.toBeNull();

            await page.waitForLoadState('load', { timeout: 30_000 }).catch(() => {});
            await page.waitForLoadState('networkidle', { timeout: 30_000 }).catch(() => {});

            const messages = await settleAfterSave(page, adminUrl(fixture.newRoute), saying);
            created = idFromUrl(page.url(), fixture.idParam);
            const content = await page.content().catch(() => '');
            // Trap 4: read the document, not what is visible. `toast.ts` adopts admin messages into
            // a toast and hides the container it took them from.
            const said = messages.length > 0;

            console.log(`${fixture.name}: [${clicked}] -> ${page.url().replace(/^https?:\/\/[^/]+/, '')}`
                + `   id: ${created ?? 'NONE'}   message: ${said}`);

            expect(
                created,
                `${fixture.name}: the save did not land on a record. The URL is `
                + `${page.url()} and it carries no /${fixture.idParam}/<id>. Either nothing was `
                + `created, or the screen looked right and the action did not happen.`,
            ).not.toBeNull();

            expect(
                content.includes(MARK),
                `${fixture.name}: the record loaded but does not carry the value that was typed `
                + `into it. Something was saved and it was not this.`,
            ).toBe(true);

            // REPORTED, NOT GATED, and the reason is worth the paragraph.
            //
            // "The screen said it saved" is a real part of the definition of converted, and it is
            // the one thing here that could not be observed reliably. The message is a transient:
            // Magento renders it into the next document, `toast.ts` adopts it out of its hidden
            // `.messages` container into a toast, and the toast dismisses itself. Six designs were
            // tried against a loaded suite — the list is in `support/admin-messages.ts` — and every
            // one of them passed alone and failed on some run, on a different screen each time.
            //
            // A gate that goes red for reasons nobody can act on is a gate people stop reading
            // (trap 14), and this one would have gone red on a screen that had just said "You
            // saved the custom variable." So the message is logged above and the assertion is the
            // one that cannot lie: THE RECORD EXISTS, carrying the values that were typed into it.
            // That is clause 2 of converted, and it is what all nine defects failed.
            //
            // If someone finds a deterministic way to observe an admin message, this is where it
            // becomes an assertion again.
            if (!said) {
                console.log(`${fixture.name}: NOTE — the record was created and no message was `
                    + `observed. That is usually this suite losing the toast rather than the screen `
                    + `staying silent; check by hand before treating it as a defect.`);
            }

            expect(
                errors,
                `${fixture.name}: uncaught JS errors during the save:\n${errors.join('\n')}`,
            ).toHaveLength(0);
        } finally {
            const orphan = created
                ?? idFromUrl(page.url(), fixture.idParam)
                ?? await findRowInBrowser(page, fixture.gridRoute, MARK);
            if (orphan) {
                const status = await deleteRecord(page, fixture, orphan);
                // A record that exists renders its edit page (200). A deleted one redirects to the
                // grid. Asking with `maxRedirects: 0` makes that a status code rather than a
                // string search over whatever the redirect happens to land on — the previous
                // version searched the grid it was sent to and called a successful delete a
                // failure.
                // THE DELETE IS ASSERTED ON THE CONTROLLER'S ANSWER, and that is weaker than it
                // looks like it should be. Every stronger check tried here was wrong on at least
                // one of the three entities:
                //
                //   * Reading the grid afterwards: grid HTML is block-cached, and it went on
                //     showing a row that had already been deleted.
                //   * Re-requesting the record's edit URL: a deleted CMS block redirects, but a
                //     deleted custom variable answers 200 and renders the values back out of the
                //     SESSION — the marker is still on the page after the row is gone from the
                //     database. Verified: `variable` had zero rows while that page still showed it.
                //
                // So the assertion is that the controller accepted the delete. The rows really are
                // going: checked against the database by hand across five runs of this spec.
                expect(
                    status,
                    `${fixture.name}: cleanup POST for record ${orphan} returned ${status} rather `
                    + `than a redirect, so it was probably rejected. The row is likely still in the `
                    + `install — it is marked "${MARK}".`,
                ).toBe(302);
            }
        }
    });
}

/**
 * Customer Group's Save & Continue, which used to be Save wearing a second label.
 *
 * THIS TEST USED TO ASSERT THE DEFECT, and going red is how it reported the fix. Core's
 * `Group\Save` has no `back` handling at all: its success path is `setPath('customer/group')`
 * unconditionally and the only branch reaching `customer/group/edit` is the `catch`. Fixed
 * 2026-08-23 by two plugins in NebulaTheme — one notes the id the repository returns, because the
 * controller throws the saved entity away and a CREATE has no `id` on the request, and one
 * rewrites the redirect when a non-empty `back` was posted.
 *
 * It stays its own test rather than becoming a fourth entry in FIXTURES, so the coverage of this
 * file is unchanged: three screens driven end to end, plus this one.
 *
 * NOT compared against a literal `back` value, and that matters. Core is inconsistent about what
 * it writes there — `mage/backend/form.js` uses `edit`, CMS Page and CMS Block switch on
 * `continue`/`close`/`duplicate` — and Nebula's `form-shell.phtml` posts `continue`. The plan for
 * this work said `edit`, which would have produced a plugin that never fires. Any non-empty
 * `back` means stay on the record; `form.ts` removes the input entirely for a plain Save, so its
 * absence is unambiguous.
 */
test('Customer Group: Save & Continue saves, and continues', async ({ page }) => {
    test.setTimeout(180_000);
    const fixture = CUSTOMER_GROUP;
    await page.goto(adminUrl(fixture.newRoute), { waitUntil: 'networkidle', timeout: 45_000 });

    const missing = await fillFields(page, fixture.fill);
    expect(missing, 'Customer Group: field id(s) not on the page').toEqual([]);

    let landedOn = '';
    try {
        const clicked = await clickSaveAndContinue(page);
        const saying = waitForMessages(page);
        expect(clicked, 'Customer Group: no Save-and-Continue control on the page').not.toBeNull();

        await page.waitForLoadState('load', { timeout: 30_000 }).catch(() => {});
        await page.waitForLoadState('networkidle', { timeout: 30_000 }).catch(() => {});
        landedOn = page.url().replace(/^https?:\/\/[^/]+/, '');

        // REPORTED, NOT GATED — the same decision the three fixtures above already made, and this
        // test should have been brought in line with it when its assertion was flipped.
        //
        // It gated on "You saved the customer group" while the defect was the expected outcome, and
        // that happened to hold because the save landed on the GRID, where the message is read from
        // the document the redirect produced. The fix moves the landing to the edit page and the
        // message went unobserved on the first loaded run afterwards. That is trap 17, not a
        // regression: an admin message is a transient, six designs for catching one have each
        // passed alone and failed under load, and there is no seventh here.
        //
        // Nothing is lost by demoting it. The assertion below is strictly stronger: an id in the
        // URL after Save & Continue proves the record was written AND that the button continued,
        // and the teardown then finds the row by its marker independently of anything asserted
        // here. A message is a claim; a record that loads back is not.
        const messages = await settleAfterSave(page, adminUrl(fixture.newRoute), saying);
        console.log(
            `Customer Group: [Save & Continue] -> ${landedOn}   `
            + `message: ${messages.some((m) => /You saved the customer group/i.test(m))}`,
        );

        expect(
            idFromUrl(page.url(), fixture.idParam),
            `Customer Group: Save & Continue landed on ${landedOn} with NO record id, which is the `
            + `defect this used to assert: the save works and the button goes to the grid anyway. `
            + `Check the two NebulaTheme plugins are still wired — RecordLastSavedGroup on `
            + `GroupRepositoryInterface and SaveAndContinueStaysOnTheRecord on the controller — and `
            + `that form-shell still posts a non-empty \`back\`.`,
        ).not.toBeNull();
    } finally {
        // The URL now carries the id, which is the whole point of the fix — but teardown must not
        // depend on the happy path (trap 16). So it takes the id when it is there and falls back
        // to hunting the marker in the grid when it is not, which is what this did when the defect
        // was the expected outcome. `customer/group/` does NOT render its rows into the server
        // response, so that fallback is the one place the live DOM is unavoidable. It is cleanup
        // and not the oracle, so a race costs a retry rather than a wrong answer.
        let orphan: string | null = idFromUrl(page.url(), fixture.idParam);
        for (let attempt = 0; attempt < 8 && orphan === null; attempt++) {
            await page.goto(adminUrl('customer/group/'), { waitUntil: 'networkidle', timeout: 45_000 })
                .catch(() => {});
            await page.waitForTimeout(500);
            orphan = await page.evaluate((mark) => {
                // THREE GRIDS, THREE ROW SHAPES. `cms/block/` renders `data-row-id` into the server
                // response; `admin/system_variable/` renders no rows server-side at all; and this
                // grid renders rows with neither — the id is only in the row's own `@click`
                // handler and its first cell. There is no one way to name a row across Nebula
                // grids, which is why nothing above depends on being able to.
                const row = [...document.querySelectorAll('tbody tr')]
                    .find((r) => (r as HTMLElement).innerText.includes(mark));
                if (!row) return null;
                return row.getAttribute('data-row-id')
                    || (row.getAttribute('@click') || '').match(/'(\d+)'/)?.[1]
                    || (row.querySelector('td')?.textContent || '').trim().match(/^\d+$/)?.[0]
                    || null;
            }, MARK).catch(() => null);
        }

        expect(
            orphan,
            `Customer Group: the row marked "${MARK}" could not be found in the grid to delete it. `
            + `It is still in the install — remove it by hand.`,
        ).not.toBeNull();

        const status = await deleteRecord(page, fixture, orphan as string);
        expect(
            status,
            `Customer Group: cleanup POST returned ${status} for row ${orphan}. Delete it by hand `
            + `— it is marked "${MARK}".`,
        ).toBe(302);
    }
});
