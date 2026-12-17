import { test, expect, Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { demo, demoPassword, signInAs } from '../support/roles';

/**
 * Browser cover for the Nebula Pro dashboard (Nebula_Dashboard).
 *
 * The dashboard holds more client-side state than anything else in the admin — a grid-board
 * layout, workspaces with a switcher and an access sheet, a widget picker, per-widget config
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
 * Every test works inside a workspace it created and deletes, so it cannot disturb the test
 * admin's real dashboard, and it never touches another user's — a workspace is owned by its
 * creator and the server refuses a non-owner's layout and widget changes.
 *
 * ## Serial
 *
 * One active workspace exists per admin user at a time and `Workspace\Open` moves it, so two of
 * these running concurrently would each be switching the other's context.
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

const WORKSPACE_A = 'PW Workspace A';
const WORKSPACE_B = 'PW Workspace B';

async function openDashboard(page: Page): Promise<void> {
    await page.goto(adminUrl(DASHBOARD_ROUTE), { waitUntil: 'domcontentloaded' });
    // Alpine mounts after DOMContentLoaded and grid-board lays out after that.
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

/** Create a workspace through the switcher's New workspace modal and leave it active. */
async function createWorkspace(page: Page, name: string): Promise<void> {
    await page.locator('[data-role="nebula-dashboard-workspace-toggle"]').click();
    await page.locator('.nebula-dashboard-workspaces__footer-action', { hasText: 'New workspace' }).click();

    const modal = page.locator('.nebula-dashboard-modal--workspace');
    await expect(modal).toBeVisible();
    await modal.locator('#nebula-workspace-name').fill(name);
    await modal.locator('.nebula-dashboard-modal__actions .nebula-btn--primary').click();
    await expect(modal).toBeHidden();

    await expect(page.locator('.nebula-dashboard-workspaces__name')).toHaveText(name);
}

/** Delete a workspace by name if the switcher lists one. Best effort; never throws. */
async function deleteWorkspaceIfExists(page: Page, name: string): Promise<void> {
    try {
        await page.locator('[data-role="nebula-dashboard-workspace-toggle"]').click();
        const item = page.locator('.nebula-dashboard-workspaces__item', { hasText: name }).first();
        if ((await item.count()) === 0) {
            await page.keyboard.press('Escape');
            return;
        }
        await item.hover();
        await item.locator('.nebula-dashboard-workspaces__actions .nebula-dashboard-workspaces__action--danger').first().click();
        await item.locator('.nebula-dashboard-workspaces__confirm .nebula-dashboard-workspaces__action--danger')
            .first().click();
        await expect(item).toBeHidden({ timeout: 5000 });
    } catch {
        // A failed test can leave the menu in any state; the next test opens a fresh page.
    }
}

/** Enter Arrange mode; Add widget, Save and Cancel live in its dock. */
async function arrange(page: Page): Promise<void> {
    await page.locator('[data-role="nebula-dashboard-customize"]').click();
    await expect(page.locator('[data-role="nebula-dashboard-dock"]')).toBeVisible({ timeout: 15000 });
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

/** Persist whatever Arrange mode is holding; the dock closes once the save lands. */
async function saveChanges(page: Page): Promise<void> {
    const save = page.locator('[data-role="nebula-dashboard-save"]');
    await expect(save).toBeEnabled();
    await save.click();
    await expect(page.locator('[data-role="nebula-dashboard-dock"]')).toBeHidden({ timeout: 15000 });
}

test.describe.serial('Nebula Pro dashboard', () => {
    test.beforeEach(async ({ page }) => {
        await skipUnlessProDashboard(page);
    });

    test.afterEach(async ({ page }) => {
        await openDashboard(page);
        for (const name of [WORKSPACE_A, WORKSPACE_B]) {
            await deleteWorkspaceIfExists(page, name);
        }
    });

    /**
     * The switcher's whole job. A switcher that renders every workspace and always reopens on the
     * same one is indistinguishable from a working one until a reload, which is why the reload is
     * the assertion rather than the click.
     */
    test('switching workspace survives a reload', async ({ page }) => {
        await openDashboard(page);
        await createWorkspace(page, WORKSPACE_A);
        await createWorkspace(page, WORKSPACE_B);

        await page.locator('[data-role="nebula-dashboard-workspace-toggle"]').click();
        await page.locator('.nebula-dashboard-workspaces__item', { hasText: WORKSPACE_A })
            .first().locator('.nebula-dashboard-workspaces__select').click();
        await expect(page.locator('.nebula-dashboard-workspaces__name')).toHaveText(WORKSPACE_A);

        await openDashboard(page);
        await expect(
            page.locator('.nebula-dashboard-workspaces__name'),
            'the active workspace did not survive a reload, so Open stored nothing',
        ).toHaveText(WORKSPACE_A);
    });

    /**
     * Geometry persistence, asserted on the `data-w` grid-board keeps on each item rather than on
     * pixels. The layout controller stores exactly those numbers, so comparing them across a reload
     * asks the real question; rendered positions would ask about the browser's column maths.
     *
     * The resize goes through the keyboard: Shift+Arrow on a focused item is a real user path that
     * fires the same change a pointer resize does, and it needs no pointer coordinates.
     */
    test('a resized widget keeps its geometry across a reload', async ({ page }) => {
        await openDashboard(page);
        await createWorkspace(page, WORKSPACE_A);
        await arrange(page);
        const card = await addWidget(page, TEST_WIDGET);
        const item = page.locator('grid-board > [data-grid-item]').filter({ has: card }).first();

        const before = Number(await item.getAttribute('data-w'));
        expect(before, 'the new card carries no data-w, so grid-board never took it').toBeGreaterThan(0);
        const narrower = before >= 8;
        const target = narrower ? before - 1 : before + 1;

        await item.focus();
        await page.keyboard.press(narrower ? 'Shift+ArrowLeft' : 'Shift+ArrowRight');
        await expect
            .poll(async () => Number(await item.getAttribute('data-w')), {
                message: 'grid-board did not take the keyboard resize, so there is nothing to persist',
                timeout: 10000,
            })
            .toBe(target);

        await saveChanges(page);
        await openDashboard(page);

        const reloadedCard = page.locator(`.nebula-dashboard-card[data-widget-type="${TEST_WIDGET}"]`).first();
        await expect(reloadedCard).toBeVisible();
        const reloadedItem = page.locator('grid-board > [data-grid-item]').filter({ has: reloadedCard }).first();
        expect(
            Number(await reloadedItem.getAttribute('data-w')),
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
        await createWorkspace(page, WORKSPACE_A);
        await arrange(page);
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
        await createWorkspace(page, WORKSPACE_A);
        await arrange(page);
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
        await createWorkspace(page, WORKSPACE_A);
        await arrange(page);
        await page.locator('[data-role=\"nebula-dashboard-add-widget\"]').click();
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
        await createWorkspace(page, WORKSPACE_A);
        await arrange(page);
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

        // A shared preset is copied to the role's own workspace first; arrange() waits for that.
        await arrange(page);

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
