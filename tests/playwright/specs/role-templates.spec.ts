/**
 * One assertion per shipped role template.
 *
 * Every template's description makes a claim, and until now nothing checked any
 * of them. The unit tests prove the resource SET resolves correctly; these prove
 * Magento then refuses the route, which is a different question and the one a
 * merchant actually cares about.
 *
 * Each spec asserts BOTH directions where it can — something the role must
 * reach, and something it must not. A denial-only test passes just as happily
 * against a role that can reach nothing at all, including a broken seed, and
 * would report green while proving the opposite of what it claims.
 *
 * Requires:  NEBULA_DEMO_PASSWORD='…' php tests/playwright/fixtures/seed-roles.php
 * Cleans up: php tests/playwright/fixtures/teardown-roles.php
 */

import { test, expect } from '@playwright/test';
import {
    demo, demoPassword, signInAs, expectDenied, expectAllowed, assertRoutesAreObservable,
} from '../support/roles';
import { env } from '../support/env';

// Each demo user needs its own session, so no shared storageState and no
// parallelism within the file — ten logins against one Magento is enough to
// trip its own login throttling.
test.describe.configure({ mode: 'serial' });

/**
 * SKIPPED, not failed, when the install has not been seeded.
 *
 * These specs need three things at once: a reachable Magento, demo admin users that only
 * exist after `fixtures/seed-roles.php` has run against it, and the password that seed was
 * run with. On an install where the third is absent the other two cannot be checked either,
 * and fourteen reds that mean "nobody exported a variable" are not a quality signal — they
 * are the noise that teaches everyone to stop reading the report.
 *
 * A skip is not a pass. Playwright counts it separately and prints this reason next to it,
 * so the gap stays visible instead of being smuggled into a green.
 *
 * This does NOT relax the rule in README's "The `roles` project is a manual gate": there is
 * still no fallback credential, because signing in as the super-admin would assert that a
 * Sales Agent cannot issue a credit memo while holding permission to do exactly that. Refusing
 * to guess a password is load-bearing. Being red about it was not.
 */
test.skip(
    !demoPassword,
    'NEBULA_DEMO_PASSWORD is unset, so this install has no seeded demo roles. '
    + 'Run: export NEBULA_DEMO_PASSWORD=… && php tests/playwright/fixtures/seed-roles.php, '
    + 'then npx playwright test --project=roles. See README, "The `roles` project is a manual gate".',
);

test.describe('role templates enforce what they advertise', () => {
    test('the environment can observe route access at all', async ({ page }) => {
        // Runs first and guards every assertion after it. If a role holding the
        // ROOT resource cannot land on a route, route access is not observable
        // here and every denial below would pass for the wrong reason. This is
        // the check whose absence made the first version of this file report
        // four green tests while proving nothing.
        await signInAs(page, demo.developer);
        await assertRoutesAreObservable(page);
        await expectAllowed(page, 'admin/system_config/');
    });

    test('Store Owner runs the business but cannot reach cache tools', async ({ page }) => {
        await signInAs(page, demo.owner);
        await expectAllowed(page, 'sales/order/');
        await expectDenied(page, 'admin/cache/');
    });

    test('Store Manager cannot change how the shop is configured', async ({ page }) => {
        await signInAs(page, demo.manager);
        await expectAllowed(page, 'catalog/product/');
        // A concrete section, not bare admin/system_config/. The bare route
        // resolves "first section this user may see", and for a user who may
        // see none, core's PayPal StructurePlugin dereferences $pathParts[0]
        // and throws "Undefined array key 0" — a 500 instead of a denial. Core
        // bug, not Nebula's, and not this test's to prove; see D36.
        await expectDenied(page, 'admin/system_config/edit/section/general/');
    });

    test('Merchandiser ranges product and sees no personal data', async ({ page }) => {
        await signInAs(page, demo.merchandiser);
        await expectAllowed(page, 'catalog/product/');
        await expectDenied(page, 'customer/index/');
        await expectDenied(page, 'sales/order/');
    });

    test('Content and Marketing edits content but not orders', async ({ page }) => {
        await signInAs(page, demo.content);
        await expectAllowed(page, 'cms/page/');
        await expectAllowed(page, 'catalog/product/');
        await expectDenied(page, 'sales/order/');
    });

    test('Sales Agent processes orders but cannot issue a credit memo', async ({ page }) => {
        // The claim the plan uses as its example of documentation-until-tested.
        await signInAs(page, demo.sales);
        await expectAllowed(page, 'sales/order/');
        await expectDenied(page, 'sales/creditmemo/');
    });

    test('Sales Supervisor can reach credit memos, which is the whole split', async ({ page }) => {
        // The counterpart to the test above: without it, "Sales Agent is denied"
        // could mean the resource is unreachable for everyone.
        await signInAs(page, demo.supervisor);
        await expectAllowed(page, 'sales/creditmemo/');
    });

    test('Customer Service answers customers and touches no catalog', async ({ page }) => {
        await signInAs(page, demo.service);
        await expectAllowed(page, 'customer/index/');
        await expectDenied(page, 'catalog/product/');
    });

    test('Finance reconciles and cannot edit the catalog', async ({ page }) => {
        await signInAs(page, demo.finance);
        await expectAllowed(page, 'reports/report_sales/sales/');
        await expectDenied(page, 'catalog/product/');
    });

    test('Analyst looks and does not touch', async ({ page }) => {
        await signInAs(page, demo.analyst);
        await expectAllowed(page, 'admin/dashboard/');
        await expectDenied(page, 'sales/order/');
        await expectDenied(page, 'catalog/product/');
    });
});

test.describe('field-level product ACL is enforced on the POST', () => {
    /**
     * The assertion that would have caught D34 — and the first version of it
     * could not have, which is worth recording because it failed the same way
     * D34 did.
     *
     * It POSTed a price change as a denied role and then asserted the product
     * edit page did not show "0.01". It never could: `product[price]` is not
     * rendered on that form at all on this install, so the check was against a
     * string that is never present and passed no matter what. Granting the role
     * the very permission under test did not turn it red. Meanwhile the POST had
     * genuinely changed the price in the database — the test was blind to the
     * exact thing it existed to catch.
     *
     * The oracle now is the guard's own error message, which only appears when
     * AuthorizationException was thrown, plus a positive control proving the
     * same POST succeeds for a role that holds the permission. Without the
     * control, "the price did not change" is equally satisfied by a POST that
     * silently failed for an unrelated reason.
     */
    const PRICE_DENIED = /Not enough permissions to edit the product field/i;

    async function openFirstProduct(page: import('@playwright/test').Page): Promise<string> {
        await page.goto(`${env.adminUrl}/catalog/product/`);
        const editHref = await page.locator('a[href*="catalog/product/edit/id/"]').first()
            .getAttribute('href');
        expect(editHref, 'No product row to edit — is the catalog empty?').toBeTruthy();

        await page.goto(editHref!);
        return editHref!;
    }

    async function postField(page: import('@playwright/test').Page, name: string, value: string) {
        const editHref = await openFirstProduct(page);
        const formKey = await page.locator('input[name="form_key"]').first().inputValue();
        expect(formKey, 'No form_key on the product edit page.').not.toBe('');

        // Submit through the page so cookies, session and form key are the
        // browser's own — a hand-built request is a different client.
        await page.evaluate(
            ([url, key, field, value]) => {
                const f = document.createElement('form');
                f.method = 'POST';
                f.action = url as string;
                for (const [n, v] of [['form_key', key], [field, value]]) {
                    const i = document.createElement('input');
                    i.name = n as string;
                    i.value = v as string;
                    f.appendChild(i);
                }
                document.body.appendChild(f);
                f.submit();
            },
            [editHref.replace('/edit/', '/save/'), formKey, name, value],
        );

        await page.waitForLoadState('networkidle');
        return page.locator('body').innerText();
    }

    test('a role WITH the permission is not refused — the control', async ({ page }) => {
        // Runs FIRST, and not only because it is the control. It parks the
        // price at a known 45.00, so the denied test below always posts a
        // real change. Without that the two tests are order-dependent: a
        // previous run leaving the price at 0.01 makes posting 0.01 a no-op,
        // the guard correctly stays silent, and the denial test fails for a
        // reason that has nothing to do with permissions.
        await signInAs(page, demo.manager);
        const body = await postField(page, 'product[price]', '45.00');

        expect(
            PRICE_DENIED.test(body),
            'A role that HOLDS product_price was refused — the guard is over-firing.',
        ).toBe(false);
    });
    test('a role WITHOUT the permission is refused (D34)', async ({ page }) => {
        await signInAs(page, demo.content);
        const body = await postField(page, 'product[price]', '0.01');

        expect(
            PRICE_DENIED.test(body),
            'No authorization error after a denied role POSTed a price change — '
            + 'the save-side guard did not fire.',
        ).toBe(true);
    });

    const STOCK = 'product[stock_data][min_qty]';
    const STOCK_DENIED = /does not allow changing product inventory/i;

    test('a role WITH the inventory permission sees the section and may post stock', async ({ page }) => {
        await signInAs(page, demo.manager);
        const body = await postField(page, STOCK, '0');

        expect(STOCK_DENIED.test(body), 'A role that HOLDS product_inventory was refused.').toBe(false);
        await openFirstProduct(page);
        await expect(page.locator('[data-nebula-section=inventory]')).toHaveCount(1);
    });

    test('a role WITHOUT the inventory permission has no section and is refused', async ({ page }) => {
        await signInAs(page, demo.content);
        // The control above left the threshold at 0, so this is always a change.
        const body = await postField(page, STOCK, '3');

        expect(STOCK_DENIED.test(body), 'A denied role posted stock and was not refused.').toBe(true);
        await expect(page.locator('form[action*="product/save"]').first()).toBeAttached();
        await expect(page.locator('[data-nebula-section=inventory]')).toHaveCount(0);
    });

});

test.describe('the Cmd-K palette is ACL-filtered', () => {
    /**
     * The palette's whole design claim is that it lists the same ACL-filtered
     * menu the sidebar draws, so it can never offer a page the role cannot open.
     * That is a claim about a JOIN between two subsystems, and the cheapest way
     * for it to be quietly false is for the palette to build its own list.
     *
     * Asserted in both directions on one item: a Sales Supervisor sees Credit
     * Memos in the palette, an Analyst does not. A one-sided check would pass
     * against a palette that is simply empty.
     */
    async function paletteLabels(page: import('@playwright/test').Page): Promise<string[]> {
        await page.goto(`${env.adminUrl}/admin/dashboard/`);
        return page.evaluate(() => {
            const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
            if (!el) return [];
            // @ts-expect-error Alpine is a page global
            return Alpine.$data(el).items.map((i: { label: string }) => i.label);
        });
    }

    test('a Sales Supervisor finds Credit Memos in it', async ({ page }) => {
        await signInAs(page, demo.supervisor);
        const labels = await paletteLabels(page);

        expect(labels.length, 'The palette rendered no items at all.').toBeGreaterThan(0);
        expect(labels).toContain('Credit Memos');
    });

    test('an Analyst does not — the palette cannot offer what the role cannot open', async ({ page }) => {
        await signInAs(page, demo.analyst);
        const labels = await paletteLabels(page);

        expect(labels.length, 'The palette rendered no items at all.').toBeGreaterThan(0);
        expect(labels).not.toContain('Credit Memos');
        expect(labels).not.toContain('Products');
    });
});

test.describe('the Cmd-K palette does not leak records either', () => {
    /**
     * The palette gained a second half: customers, orders, products, categories, the three sales
     * documents, CMS pages and blocks, and cart price rules. Ten entities, fetched from `nebula/selection/search` rather
     * than serialised into the page. That moved the ACL question somewhere a unit test cannot
     * follow it.
     *
     * The unit tests prove the ViewModel asks each source for its declared resource and drops the
     * alias when `isAllowed` says no. They mock `isAllowed`, so what they cannot prove is that the
     * REAL ACL agrees, that the page honours the answer, or that the endpoint refuses
     * independently. Three separate pieces of wiring, and this is the only place all three are real
     * at once.
     *
     * It matters more here than for the menu half. A menu leak tells an unauthorised admin that a
     * screen exists; a record leak hands them a customer's name and email address on a keystroke.
     *
     * WHY THE EXPECTED SET IS SPELT OUT PER ROLE rather than asserted as "some" or "none".
     *
     * Five templates below hold SOME of the ten and not others, which is the case that matters:
     * an assertion that a role with no permissions sees nothing passes just as happily against a
     * filter that switches all records off together. Content and Marketing seeing pages, blocks and
     * cart price rules while seeing no customer and no order is the only shape that proves the
     * filter discriminates PER SOURCE, and it is the shape a bug would most plausibly get wrong.
     * A Merchandiser seeing products and categories and nothing else is the same proof from the
     * catalog side.
     *
     * The sets were read off the live TemplateRegistry on 2026-09-14 and the catalog columns off
     * roles.xml on 2026-10-31, not assumed. If a template is
     * re-scoped, THIS TABLE SHOULD BE UPDATED TO MATCH THE NEW GRANTS, never relaxed to whatever
     * the code now returns — a test rewritten to agree with the code has stopped being a test.
     *
     * RUNNING JUST THE PALETTE, which is what you almost always want:
     *
     *     npx playwright test --project=roles --grep "Cmd-K palette"
     *
     * Fourteen tests, both describes, both halves. `--grep` on the full title of EITHER describe
     * silently selects one half and passes — greens that answered a question nobody asked. Grep the
     * shared phrase, and read the test NAMES back from `--list` before trusting a count: a wrong
     * selector returns the number you predicted, because the selector and the prediction come from
     * the same belief about what is in the file.
     *
     * The rest of this file needs `admin/security/use_form_key` off for its route-level assertions
     * (#242). These fourteen do not, for the reason given on `probe()` below, so running the palette
     * alone needs no config change on the install.
     *
     * ACCEPTANCE IS `14 passed, 0 skipped`, AND THE SKIP COUNT IS NOT OPTIONAL.
     * `NEBULA_DEMO_PASSWORD` must be exported for the TEST command as well as for the seed.
     * Without it these skip rather than fail, and a skip in a report reads as a pass to anyone
     * scanning the total. A run with a non-zero skip count has not answered the question.
     */
    type Expectation = { user: typeof demo[keyof typeof demo]; offered: string[]; withheld: string[] };

    const ALL = [
        'customer', 'sales_order', 'catalog_product', 'catalog_category', 'sales_invoice',
        'sales_shipment', 'sales_creditmemo', 'cms_page', 'cms_block', 'sales_rule',
    ];

    const without = (...offered: string[]) => ALL.filter((a) => !offered.includes(a));

    const MATRIX: Record<string, Expectation> = {
        // Holds none of the ten. The floor case.
        'an Analyst': { user: demo.analyst, offered: [], withheld: ALL },
        // Catalog only: products and categories, no person and no order.
        'a Merchandiser': {
            user: demo.merchandiser,
            offered: ['catalog_product', 'catalog_category'],
            withheld: without('catalog_product', 'catalog_category'),
        },
        // Content and the catalog it edits. The per-source proof, in the direction a content role runs.
        'Content and Marketing': {
            user: demo.content,
            offered: ['catalog_product', 'catalog_category', 'cms_page', 'cms_block', 'sales_rule'],
            withheld: without('catalog_product', 'catalog_category', 'cms_page', 'cms_block', 'sales_rule'),
        },
        // Sales, but no credit memos and no content. The per-source proof the other way, and the
        // sharpest one: invoice and credit memo are siblings, so a filter that grouped "sales
        // documents" together instead of checking each resource would fail exactly here.
        'a Sales Agent': {
            user: demo.sales,
            offered: ['customer', 'sales_order', 'sales_invoice', 'sales_shipment'],
            withheld: without('customer', 'sales_order', 'sales_invoice', 'sales_shipment'),
        },
        // People but no paperwork.
        'Customer Service': {
            user: demo.service,
            offered: ['customer', 'sales_order'],
            withheld: without('customer', 'sales_order'),
        },
        // Money only: invoices and credit memos, but NOT shipments, which carry no money.
        Finance: {
            user: demo.finance,
            offered: ['sales_invoice', 'sales_creditmemo'],
            withheld: without('sales_invoice', 'sales_creditmemo'),
        },
    };

    type PaletteConfig = { sources: { alias: string; label: string }[]; searchUrl: string; items: number };

    async function paletteConfig(page: import('@playwright/test').Page): Promise<PaletteConfig> {
        await page.goto(`${env.adminUrl}/admin/dashboard/`);
        return page.evaluate(() => {
            const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
            if (!el) return { sources: [], searchUrl: '', items: 0 };
            // @ts-expect-error Alpine is a page global
            const data = Alpine.$data(el);
            return { sources: data.sources, searchUrl: data.searchUrl, items: data.items.length };
        });
    }

    /**
     * Probe the endpoint from the page's own context, using the URL the PAGE rendered rather than
     * one built here.
     *
     * An admin URL carries a per-route secret key. A hand-built one never reaches the controller:
     * it redirects to the dashboard and answers 200 with HTML, which at a glance is
     * indistinguishable from a refusal (#242). The palette's own config carries the keyed URL, so
     * there is nothing to construct, and that is also why these specs need no config change when
     * the rest of this file does.
     *
     * Returns the status AND a slice of the body, because the inverse trap is just as real: a 403
     * that is genuine but produced by an expired session or a missing form key would be read as
     * proof of an ACL that never ran. `adminhtml_denied` in the body tells those apart.
     */
    async function probe(
        page: import('@playwright/test').Page,
        searchUrl: string,
        alias: string,
    ): Promise<{ status: number; contentType: string; body: string }> {
        return page.evaluate(async ([url, source]) => {
            const sep = url.indexOf('?') === -1 ? '?' : '&';
            const response = await fetch(`${url}${sep}source=${encodeURIComponent(source)}&q=example&limit=5`);
            return {
                status: response.status,
                contentType: response.headers.get('content-type') ?? '',
                // NOT sliced. The markers that tell a real denial from a redirect sit after this
                // admin's <head>, which is itself several thousand characters, so a truncated body
                // made a correct 403 look like the wrong page. Messages slice; assertions do not.
                body: await response.text(),
            };
        }, [searchUrl, alias] as const);
    }

    /**
     * Asserts a 200 actually carried the search contract.
     *
     * The status alone is worth nothing here, and this is the more dangerous direction of the two.
     * A role that has been redirected — to `tfa/tfa/accessdenied`, to a login, to the dashboard —
     * gets 200 and an HTML page, and a status-only assertion reads that as "the endpoint served
     * records to someone who may not see them". On 2026-09-18 it did exactly that and the finding
     * was a redirect. **A leak reported that does not exist is worse than one missed**: it is
     * escalated, it costs a day, and it teaches everyone to discount the next one.
     *
     * So a 200 counts only when the content type is JSON AND the parsed body carries `items`.
     * Both halves: the type alone would accept a JSON error envelope, and searching the raw text
     * for the word alone would accept an HTML page that happens to contain it. An unparseable body
     * fails here rather than falling through to a soft pass.
     */
    function expectSearchContract(answer: { contentType: string; body: string }, alias: string): void {
        expect(answer.contentType, `"${alias}" answered 200 with ${answer.contentType || 'no content type'}, `
            + `not JSON, so the request was redirected rather than served. Body begins: `
            + `${answer.body.slice(0, 120)}`).toContain('application/json');

        let parsed: unknown;
        try {
            parsed = JSON.parse(answer.body);
        } catch {
            throw new Error(`"${alias}" answered 200 with JSON that will not parse: ${answer.body.slice(0, 200)}`);
        }

        expect(parsed, `"${alias}" answered 200 with JSON that carries no "items" key.`)
            .toHaveProperty('items');
    }

    for (const [who, expected] of Object.entries(MATRIX)) {
        test(`${who} is offered exactly what the role may open`, async ({ page }) => {
            await signInAs(page, expected.user);
            const { sources, searchUrl, items } = await paletteConfig(page);

            // The control, and it has to come first. Every role below still gets a palette full of
            // pages it may open, so a short or empty source list means the filter did its job
            // rather than the palette, the session or the seed being broken. Without this an
            // assertion of "offered nothing" is satisfied by a page that never rendered.
            expect(items, 'The palette rendered no items at all, so nothing below means anything.')
                .toBeGreaterThan(0);
            expect(searchUrl, 'The palette shipped no search URL, so no record can ever load.').not.toBe('');

            expect(sources.map((s) => s.alias).sort()).toEqual([...expected.offered].sort());
        });

        test(`${who} is refused by the endpoint for every source it lacks`, async ({ page }) => {
            await signInAs(page, expected.user);
            const { searchUrl } = await paletteConfig(page);

            // Withholding the source from the page is one guarantee. The endpoint refusing is the
            // other, and it is the one that still has to hold when the URL is guessed rather than
            // rendered, which is the case an attacker is in.
            for (const alias of expected.withheld) {
                const { status, contentType, body } = await probe(page, searchUrl, alias);
                expect(
                    status,
                    `Expected the endpoint to refuse "${alias}" for a role that lacks its resource. `
                    + `It answered ${status} with ${contentType || 'no content type'}. A 200 here is only a leak `
                    + `if the body is the JSON contract; an HTML body means the request was redirected `
                    + `and this run proves nothing. Body begins: ${body.slice(0, 120)}`,
                ).toBe(403);
                // A 403 has to be shown to be the ACL's, and `adminhtml_denied` alone cannot do it
                // here: that string is stock Magento's denied markup, and this admin renders its
                // own. Measured 2026-09-18 — the endpoint returned a true 403 carrying Nebula's
                // denial page and this assertion failed on the marker, which is a test reporting a
                // leak-shaped failure for a refusal that worked.
                //
                // So: the body must look like a denial AND must not look like the login form. The
                // second half is the one that matters, because an expired session is the way a 403
                // arrives without any ACL check having run.
                expect(body, `"${alias}" answered 403 with the login form, so the session had `
                    + 'expired and no ACL check ran.').not.toMatch(/name="login\[username\]"|id="username"/);
                expect(body, `"${alias}" answered 403 with a page that is not the admin denial.`)
                    .toMatch(/adminhtml_denied|cannot go there|does not have permission/i);
            }

            for (const alias of expected.offered) {
                const answer = await probe(page, searchUrl, alias);
                expect(answer.status, `The endpoint refused "${alias}" for a role that holds its resource.`)
                    .toBe(200);
                expectSearchContract(answer, alias);
            }
        });
    }
});
