import { test, expect, Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { demo, demoPassword, signInAs } from '../support/roles';

/**
 * Browser cover for the Nebula Pro dashboard (Nebula_Dashboard).
 *
 * The dashboard holds more client-side state than anything else in the admin — a GridStack
 * layout, named views with a switcher and a sharing mode, a widget picker, per-widget config
 * modals, drag, resize, duplicate and delete — and until this file none of it had a browser-level
 * test. `pro-admin-routes.spec.ts` asserts that the route renders the Pro dashboard rather than
 * the stock one; it deliberately stops there, because a dashboard belonging to an admin who has
 * placed no widgets is legitimately sparse.
 *
 * What that leaves uncovered is the whole class of defect this file is for: a switcher that
 * renders and does not switch, a layout that saves and does not reload, a picker that lists a
 * widget the role may not see, a config modal that reports success and shows a value the server
 * did not store. Every one of those returns 200 and looks right in a screenshot.
 *
 * ## Tier 2, deliberately
 *
 * Per the two tiers described in this suite's README, these specs
 * inform; they do not block a merge, and they are NOT wired into `nebula-gates`. That is also the
 * argument for keeping them few: five paths, each one chosen because it cannot be asserted any
 * other way. Widget rendering, ACL resolution and the repositories all have unit cover already,
 * and duplicating it here would buy flake rather than confidence.
 *
 * ## Self-restoring
 *
 * Every test works inside a view it created and deletes, so it cannot disturb the test admin's
 * real dashboard, and it never touches another user's — a view is owned by its creator and the
 * Save controller refuses a non-owner.
 *
 * ## Serial
 *
 * One active view exists per admin user at a time and `View\SetActive` moves it, so two of these
 * running concurrently would each be switching the other's context.
 */

const DASHBOARD_ROUTE = 'admin/dashboard';

/** The widget added by the tests. Its ACL (`Magento_Sales::sales`) is one the test admin holds. */
const TEST_WIDGET = 'sales_overview';

/**
 * The widget used for the clamping tests. `recent_orders` is the one that declares a NUMBER field
 * with real bounds — `limit`, min 3, max 20 — which the config modal renders as `min`/`max`
 * attributes. `sales_overview`'s only configurable field is `period_days`, and that is a `select`,
 * so there is no out-of-bounds value to type into it.
 */
const BOUNDED_WIDGET = 'recent_orders';
const BOUNDED_FIELD = 'limit';

/**
 * A widget gated on `Magento_Backend::system`, which the content-marketing template does not
 * grant. Used only by the ACL test.
 */
const SYSTEM_WIDGET = 'module_versions';

const VIEW_A = 'PW Dashboard A';
const VIEW_B = 'PW Dashboard B';

async function openDashboard(page: Page): Promise<void> {
    await page.goto(adminUrl(DASHBOARD_ROUTE), { waitUntil: 'domcontentloaded' });
    // Alpine mounts after DOMContentLoaded and GridStack lays out after that.
    await expect(page.locator('.nebula-dashboard')).toBeVisible({ timeout: 15000 });
}

/**
 * Skip rather than fail when the Pro dashboard is not on the route.
 *
 * Without Nebula Pro, Magento's stock dashboard stays on the route. Nothing in this file can mean
 * anything there, and a red that means "Pro is not installed" is the noise that teaches people to
 * stop reading the report. Same call `pro-admin-routes.spec.ts` makes.
 */
async function skipUnlessProDashboard(page: Page): Promise<void> {
    await page.goto(adminUrl(DASHBOARD_ROUTE), { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(1200);
    const count = await page.locator('.nebula-dashboard').count();
    test.skip(
        count === 0,
        'The stock dashboard is showing, so Nebula Pro is not installed on this shop.',
    );
}

/** Create a view through the switcher's New View modal and leave it active. */
async function createView(page: Page, name: string): Promise<void> {
    await page.locator('.nebula-dashboard-views__toggle').click();
    await page.locator('.nebula-dashboard-views__new').click();

    const modal = page.locator('.nebula-dashboard-modal--view');
    await expect(modal).toBeVisible();
    await modal.locator('#nebula-view-name').fill(name);
    await modal.locator('.nebula-dashboard-modal__actions .nebula-btn--primary').click();
    await expect(modal).toBeHidden();

    await expect(page.locator('.nebula-dashboard-views__name')).toHaveText(name);
}

/** Delete a view by name if the switcher lists one. Best effort; never throws. */
async function deleteViewIfExists(page: Page, name: string): Promise<void> {
    try {
        await page.locator('.nebula-dashboard-views__toggle').click();
        const item = page.locator('.nebula-dashboard-views__item', { hasText: name }).first();
        if ((await item.count()) === 0) {
            await page.keyboard.press('Escape');
            return;
        }
        await item.locator('.nebula-dashboard-views__action--danger').first().click();
        await item.locator('.nebula-dashboard-views__confirm .nebula-dashboard-views__action--danger')
            .first().click();
        await expect(item).toBeHidden({ timeout: 5000 });
    } catch {
        // A failed test can leave the menu in any state; the next test opens a fresh page.
    }
}

/** Add a widget from the picker and return its card. */
async function addWidget(page: Page, widgetType: string) {
    await page.locator('[data-role="nebula-dashboard-add-widget"]').click();

    const picker = page.locator('.nebula-dashboard-modal--widget-picker');
    await expect(picker).toBeVisible();
    await picker.locator(`[data-role="widget-option"][data-widget-type="${widgetType}"]`).click();
    await expect(picker).toBeHidden();

    const card = page.locator(`.nebula-dashboard-card[data-widget-type="${widgetType}"]`).first();
    await expect(card).toBeVisible();

    return card;
}

/** Persist whatever edit mode is holding. */
async function saveChanges(page: Page): Promise<void> {
    const save = page.locator('[data-role="nebula-dashboard-save"]');
    await expect(save).toBeEnabled();
    await save.click();
    await expect(save).toBeDisabled({ timeout: 15000 });
}

test.describe.serial('Nebula Pro dashboard', () => {
    test.beforeEach(async ({ page }) => {
        await skipUnlessProDashboard(page);
    });

    test.afterEach(async ({ page }) => {
        await openDashboard(page);
        for (const name of [VIEW_A, VIEW_B]) {
            await deleteViewIfExists(page, name);
        }
    });

    /**
     * The switcher's whole job. A switcher that renders every view and always reopens on the same
     * one is indistinguishable from a working one until a reload, which is why the reload is the
     * assertion rather than the click.
     */
    test('switching view survives a reload', async ({ page }) => {
        await openDashboard(page);
        await createView(page, VIEW_A);
        await createView(page, VIEW_B);

        // Switch back to A explicitly, rather than relying on B having just been created.
        await page.locator('.nebula-dashboard-views__toggle').click();
        await page.locator('.nebula-dashboard-views__item', { hasText: VIEW_A })
            .first().locator('.nebula-dashboard-views__select').click();
        await expect(page.locator('.nebula-dashboard-views__name')).toHaveText(VIEW_A);

        await openDashboard(page);

        await expect(
            page.locator('.nebula-dashboard-views__name'),
            'the active view did not survive a reload, so SetActive stored nothing',
        ).toHaveText(VIEW_A);
    });

    /**
     * Geometry persistence, asserted on GridStack's own attributes rather than on pixels.
     *
     * GridStack maintains `gs-x/gs-y/gs-w/gs-h` on the `.grid-stack-item` wrapper and the layout
     * controller stores exactly those numbers, so comparing them across a reload asks the real
     * question. Comparing rendered positions would ask about the browser's column maths instead
     * and would be flaky at every viewport.
     *
     * TWO THINGS THIS DELIBERATELY DOES NOT DO, both of which were the obvious first draft.
     *
     * It does not read `data-w` off the card. Nothing ever writes that attribute — `dashboard.ts`
     * only reads it as a fallback — so a before/after comparison of it is null against null, and
     * the test passes without exercising anything.
     *
     * It does not click the card menu's "Resize". That action does not resize: `resizeCardFromMenu`
     * scrolls the card into view and adds a highlight class for 1.6 seconds. A test built on it
     * would also have compared nothing.
     *
     * So the geometry change goes through GridStack's own `update()`. That is not a shortcut around
     * the feature — the question here is whether a layout change SAVES and COMES BACK, and the drag
     * itself is GridStack's code, not Nebula's. Driving the API fires the same `change` event a drag
     * does, which is what marks the dashboard dirty and enables Save.
     */
    test('a resized widget keeps its geometry across a reload', async ({ page }) => {
        await openDashboard(page);
        await createView(page, VIEW_A);

        await page.locator('[data-role="nebula-dashboard-customize"]').click();
        const card = await addWidget(page, TEST_WIDGET);
        const item = page.locator('.grid-stack-item').filter({ has: card }).first();

        const before = Number(await item.getAttribute('gs-w'));
        expect(before, 'the new card carries no gs-w, so GridStack never took it').toBeGreaterThan(0);

        const target = before >= 8 ? before - 2 : before + 2;
        await page.evaluate(
            ({ widgetType, w }) => {
                const el = document.querySelector(`.nebula-dashboard-card[data-widget-type="${widgetType}"]`);
                const gridEl = document.querySelector('.grid-stack') as HTMLElement & { gridstack?: { update: (el: Element, opts: object) => void } };
                if (el && gridEl?.gridstack) {
                    gridEl.gridstack.update(el.closest('.grid-stack-item') as Element, { w });
                }
            },
            { widgetType: TEST_WIDGET, w: target },
        );

        await expect
            .poll(async () => Number(await item.getAttribute('gs-w')), {
                message: 'GridStack did not take the width change, so there is nothing to persist',
                timeout: 10000,
            })
            .toBe(target);

        await saveChanges(page);
        await openDashboard(page);

        const reloadedCard = page.locator(`.nebula-dashboard-card[data-widget-type="${TEST_WIDGET}"]`).first();
        await expect(reloadedCard).toBeVisible();
        const reloadedItem = page.locator('.grid-stack-item').filter({ has: reloadedCard }).first();

        expect(
            Number(await reloadedItem.getAttribute('gs-w')),
            'the width saved and did not come back, which is a layout that reports success and stores nothing',
        ).toBe(target);
    });

    /**
     * Adding a widget has to do two things and only one of them is visible in the markup. The card
     * appearing proves the picker wired up; the card leaving its loading state proves the widget's
     * data endpoint answered. A card stuck on "Loading…" is the shape of a broken data route, and
     * it renders perfectly.
     */
    test('a widget added from the picker appears and fetches its data', async ({ page }) => {
        await openDashboard(page);
        await createView(page, VIEW_A);

        await page.locator('[data-role="nebula-dashboard-customize"]').click();
        const card = await addWidget(page, TEST_WIDGET);

        const content = card.locator('[data-role="nebula-widget-content"]');
        await expect(content).toBeVisible();
        await expect(
            content,
            'the widget never left its loading state, so its data endpoint did not answer',
        ).not.toContainText(/Loading/i, { timeout: 20000 });
        await expect(
            content,
            'the widget reported an error rather than data',
        ).not.toContainText(/Unable to load|is not configured/i);
    });

    /**
     * The dashboard has two card renderers: container.phtml for a reload, and addWidgetCard for a
     * card added live. Delete swaps the menu's items block for its confirm block, and the
     * client-built menu shipped without either, so the click was swallowed with no error until a
     * reload replaced the card with server markup. The assertion is therefore on
     * the freshly added card, before any reload.
     */
    test('a freshly added widget can be deleted without a reload', async ({ page }) => {
        await openDashboard(page);
        await createView(page, VIEW_A);

        await page.locator('[data-role="nebula-dashboard-customize"]').click();
        const card = await addWidget(page, TEST_WIDGET);

        await card.locator('[data-role="nebula-widget-menu-toggle"]').click();
        // The open menu is portalled to <body>, so it is found from the page, not the card.
        const menu = page.locator('[data-role="nebula-widget-menu"]:not(.hidden)').first();
        await expect(menu).toBeVisible();
        await menu.locator('[data-action="delete"]').click();

        const confirm = menu.locator('[data-role="nebula-widget-delete-confirm"]');
        await expect(
            confirm,
            'Delete did nothing: the client-built card is missing the confirm block the phtml renders',
        ).toBeVisible();

        await confirm.locator('[data-action="delete-confirm"]').click();
        await expect(
            page.locator(`.nebula-dashboard-card[data-widget-type="${TEST_WIDGET}"]`),
            'the widget survived its confirmed delete',
        ).toHaveCount(0, { timeout: 10000 });
    });

    /**
     * The picker searches what it lists, which is what makes a 19-widget palette usable.
     */
    test('the picker search narrows the palette', async ({ page }) => {
        await openDashboard(page);
        await createView(page, VIEW_A);

        await page.locator('[data-role="nebula-dashboard-add-widget"]').click();
        const picker = page.locator('.nebula-dashboard-modal--widget-picker');
        await expect(picker).toBeVisible();

        const all = await picker.locator('[data-role="widget-option"]').count();
        expect(all, 'the picker listed no widgets at all').toBeGreaterThan(1);

        await picker.locator('[data-role="widget-search"]').fill('zzzzz-no-such-widget');
        await expect
            .poll(async () => await picker.locator('[data-role="widget-option"]:visible').count(), {
                message: 'the search box matched everything, so it is filtering nothing',
                timeout: 5000,
            })
            .toBe(0);

        await picker.locator('[data-role="close-picker"]').click();
        await expect(picker).toBeHidden();
    });

    /**
     * Server-side clamping, asserted where it is true rather than where it is displayed.
     *
     * `Widget\Save` runs every posted property through the normalizer before storing it, so a
     * value outside a field's declared bounds is clamped in the database. The card on screen now
     * agrees immediately: the save response carries the stored values and the modal repaints from
     * those, so the `test.fail()` marker that used to sit below this test is gone.
     */
    test('a config value outside its declared bounds is clamped by the server', async ({ page }) => {
        await openDashboard(page);
        await createView(page, VIEW_A);

        await page.locator('[data-role="nebula-dashboard-customize"]').click();
        const card = await addWidget(page, BOUNDED_WIDGET);

        await card.locator('[data-role="nebula-widget-menu-toggle"]').click();
        await page.locator('[data-role="nebula-widget-action"][data-action="edit"]').first().click();

        const field = page.locator(`[data-field="${BOUNDED_FIELD}"]`).first();
        test.skip(
            (await field.count()) === 0,
            `${BOUNDED_WIDGET} declares no ${BOUNDED_FIELD} field on this install, so there is no bound to exceed.`,
        );

        const max = Number(await field.getAttribute('max'));
        test.skip(
            !Number.isFinite(max) || max <= 0,
            `${BOUNDED_FIELD} declares no max, so nothing is being clamped and this test has no subject.`,
        );

        await field.fill(String(max + 500));
        await page.locator('[data-role="save"]').first().click();

        await saveChanges(page);
        await openDashboard(page);

        const reloaded = page.locator(`.nebula-dashboard-card[data-widget-type="${BOUNDED_WIDGET}"]`).first();
        const stored = JSON.parse(
            (await reloaded.getAttribute('data-configurable-properties')) || '{}'
        );

        expect(
            Number(stored[BOUNDED_FIELD]),
            'an out-of-bounds value survived the save, so the declared max is advisory',
        ).toBeLessThanOrEqual(max);
    });
});

/**
 * The ACL half, in its own describe because it signs in as somebody else.
 *
 * A widget the role may not see must be absent from the palette, not merely broken when opened.
 * The content-marketing template grants no `Magento_Backend::system`, which is what
 * `module_versions` is gated on.
 *
 * Skipped without `NEBULA_DEMO_PASSWORD`, exactly as `role-templates.spec.ts` is, and for the same
 * reason: signing in as the super-admin here would assert that a role which lacks a resource can
 * see a widget while holding the resource. Refusing to guess the password is load-bearing.
 */
test.describe.serial('Nebula Pro dashboard — widget visibility by role', () => {
    test.skip(
        demoPassword === '',
        'NEBULA_DEMO_PASSWORD is not set. Seed with: '
        + "NEBULA_DEMO_PASSWORD='…' php tests/playwright/fixtures/seed-roles.php",
    );

    test('a widget whose ACL the role lacks is absent from the palette', async ({ page }) => {
        await signInAs(page, demo.content);
        await page.goto(adminUrl(DASHBOARD_ROUTE), { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(1200);

        const dashboard = page.locator('.nebula-dashboard');
        test.skip((await dashboard.count()) === 0, 'the Pro dashboard is not showing for this role.');

        await page.locator('[data-role="nebula-dashboard-add-widget"]').click();
        const picker = page.locator('.nebula-dashboard-modal--widget-picker');
        await expect(picker).toBeVisible();

        // Both directions. A palette that lists nothing would satisfy the absence assertion alone
        // and would prove the opposite of what this test claims.
        expect(
            await picker.locator('[data-role="widget-option"]').count(),
            'the palette listed nothing at all, so the absence below proves nothing',
        ).toBeGreaterThan(0);

        await expect(
            picker.locator(`[data-role="widget-option"][data-widget-type="${SYSTEM_WIDGET}"]`),
            `${SYSTEM_WIDGET} is gated on Magento_Backend::system, which this role does not hold`,
        ).toHaveCount(0);
    });
});
