import { test, expect, Page, BrowserContext } from '@playwright/test';
import { env } from '../support/env';
import { adminUrl } from '../support/env';
import { totp } from '../support/totp';

/**
 * The one part of the dashboard that needs two identities: a view shared with an admin who does
 * not own it. The server refuses a non-owner's layout save, widget add and widget
 * delete; the client must stop OFFERING those, while still offering the widget-option edit that
 * the server does honour for any reader of the view.
 *
 * ## Why this is a separate spec from dashboard.spec.ts
 *
 * Every test in that file works inside a view the SAME admin created, because ownership is per
 * admin user id and the stored session is one admin. This defect only exists across two admins:
 * one owns the view, the other opens it shared. So this spec signs a SECOND super-admin into its
 * own context — `env.ceremonyAdminUser`, the same throwaway account the passkey ceremony uses,
 * distinct `created_by` from the stored admin, which is the only property the check requires.
 *
 * ## The trap this spec is built around
 *
 * Almost every assertion here is that a control is DISABLED or ABSENT. On this instance a click
 * that silently fails to land is indistinguishable from a control that is correctly inert, and
 * that ambiguity has already produced one wrongly filed issue. So nothing here infers state from
 * "nothing happened": it reads `disabled`, or asserts the menu entry is not in the DOM.
 *
 * The positive control — a non-owner CAN edit a widget's options and the save sticks — runs first
 * (`test.describe.serial`). It is what proves the second session is real and its clicks land; if
 * it fails, every disabled-state assertion below it is uninterpretable, so it must fail loudly and
 * first rather than being buried.
 *
 * ## Tier 2, and feature-gated
 *
 * Per this suite's README these specs inform and do not block. They also skip cleanly when the
 * served dashboard predates the ownership gating: the shared-view notice element is absent then, and
 * asserting disabled controls against code that never gated them would be a false red. The skip
 * names the PR that makes it runnable.
 */

const DASHBOARD_ROUTE = 'admin/dashboard';

/** Owned by the stored admin, shared with everyone. The non-owner opens this one. */
const SHARED_VIEW = 'PW Shared View';
/** Created by the non-owner, to prove their own views keep every affordance. */
const OWN_VIEW = 'PW Own View';

/** A widget whose ACL (`Magento_Sales::sales`) both super-admins hold. */
const TEST_WIDGET = 'sales_overview';
/** The widget with a real NUMBER field, used for the "a non-owner can still edit options" control. */
const EDITABLE_WIDGET = 'recent_orders';

async function openDashboard(page: Page): Promise<void> {
    await page.goto(adminUrl(DASHBOARD_ROUTE), { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.nebula-dashboard')).toBeVisible({ timeout: 15000 });
}

/**
 * Wait until the grid has stopped moving before interacting with a card menu.
 *
 * Data widgets fetch asynchronously and their cards reflow when the payload lands; the action menu
 * is `position: fixed`, portalled to `<body>` and repositioned against its card, so a click fired
 * mid-reflow never sees a stable target. Waiting for the network to go idle and every loading card
 * to clear removes the movement rather than racing it.
 */
async function settleDashboard(page: Page): Promise<void> {
    await page.waitForLoadState('networkidle').catch(() => { /* a polling widget would never idle */ });
    await expect(page.locator('.nebula-dashboard-card--loading')).toHaveCount(0, { timeout: 15000 });
}

/**
 * Why the served dashboard cannot be tested, or '' when it can. Two states are legitimate to skip
 * on: the Pro dashboard switched off (stock dashboard on the route), and code that predates
 * the ownership gating (the shared-view notice absent from the DOM — `x-show` toggles its visibility, not
 * its presence, once the PR is live). Asserting read-only affordances against either would be a
 * false red. Detected once against the owner's session and reported per test, because page/context
 * fixtures cannot be used in beforeAll to skip a whole describe.
 */
async function detectSkip(page: Page): Promise<string> {
    await page.goto(adminUrl(DASHBOARD_ROUTE), { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(1200);
    if ((await page.locator('.nebula-dashboard').count()) === 0) {
        return 'The stock dashboard is showing, so Nebula Pro is not installed on this shop.';
    }
    if ((await page.locator('.nebula-dashboard-shared-note').count()) === 0) {
        return 'This dashboard predates the ownership gating; the ownership gating is not present to test. '
            + 'Runnable once the gating is on Pro main and the shared checkout is fast-forwarded.';
    }
    return '';
}

/** Sign a second super-admin into its own context, answering two-step if the install challenges. */
async function signInCeremonyAdmin(context: BrowserContext): Promise<Page> {
    const page = await context.newPage();
    await page.goto(env.adminUrl, { timeout: 30_000 });
    await page.fill('#username', env.ceremonyAdminUser);
    await page.fill('#login', env.ceremonyAdminPassword);
    await page.click('button.action-login, button[type="submit"]');

    if (env.adminTotpSecret !== '') {
        const otp = page
            .locator('input[placeholder="000000"], #tfa-otp, input[name="tfa_code"], input[name="otp"]')
            .first();
        if (await otp.isVisible({ timeout: 10_000 }).catch(() => false)) {
            await otp.fill(totp(env.adminTotpSecret));
            await page.getByRole('button', { name: /verify|sign in|submit/i }).first().click();
        }
    }

    await page.waitForURL('**/admin/**', { timeout: 30_000 });
    await expect(
        page.locator('#username'),
        'ceremony admin never left the login form — check CEREMONY_ADMIN_* in .env.playwright.local',
    ).toHaveCount(0, { timeout: 15_000 });
    return page;
}

/** Create a view through the switcher, optionally sharing it with everyone, and leave it active. */
async function createView(page: Page, name: string, shareWithEveryone = false): Promise<void> {
    await page.locator('.nebula-dashboard-views__toggle').click();
    await page.locator('.nebula-dashboard-views__new').click();

    const modal = page.locator('.nebula-dashboard-modal--view');
    await expect(modal).toBeVisible();
    await modal.locator('#nebula-view-name').fill(name);

    if (shareWithEveryone) {
        const everyone = modal.locator('.nebula-dashboard-views__tile', { hasText: 'Everyone' });
        await everyone.click();
        await expect(everyone).toHaveAttribute('aria-pressed', 'true');
    }

    await modal.locator('.nebula-dashboard-modal__actions .nebula-btn--primary').click();
    await expect(modal).toBeHidden();
    await expect(page.locator('.nebula-dashboard-views__name')).toHaveText(name);
}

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

/** Switch the active view to the named one. Switching reloads the page server-side. */
async function switchToView(page: Page, name: string): Promise<void> {
    await page.locator('.nebula-dashboard-views__toggle').click();
    await page.locator('.nebula-dashboard-views__item', { hasText: name })
        .first().locator('.nebula-dashboard-views__select').click();
    await expect(page.locator('.nebula-dashboard-views__name')).toHaveText(name);
}

/**
 * Open a card's action menu and return once its Edit item is actually visible.
 *
 * The menu's click handler is delegated from the grid, attached in Alpine's init after GridStack
 * lays out — and switching a view reloads the page, so a toggle click fired too soon lands before
 * the handler exists and does nothing. The menu also portals to `<body>` on open, so a stray second
 * click would close it again. Retrying the toggle until an item is visible absorbs both without a
 * blind sleep.
 *
 * Items are matched by `:visible`, never by `.first()`: every card carries its own Edit button, so
 * with more than one widget on the view `.first()` resolves to another card's closed (hidden) menu.
 * Only the menu just opened is visible, which is the one under test.
 */
async function openCardMenu(page: Page, card: ReturnType<Page['locator']>): Promise<void> {
    const toggle = card.locator('[data-role="nebula-widget-menu-toggle"]');
    await expect(toggle).toBeVisible();
    // The menu opens `position: fixed` at the toggle's coordinates and cannot itself be scrolled
    // into view. Centring the card leaves room below the toggle for the menu to land inside the
    // viewport; a tall viewport on this context (set where it is created) keeps both cards reachable.
    await card.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await expect(async () => {
        if ((await page.locator('[data-role="nebula-widget-action"][data-action="edit"]:visible').count()) === 0) {
            await toggle.click();
        }
        await expect(
            page.locator('[data-role="nebula-widget-action"][data-action="edit"]:visible'),
        ).toHaveCount(1, { timeout: 1000 });
    }).toPass({ timeout: 10_000 });
}

test.describe.serial('Nebula Pro dashboard sharing', () => {
    let ownerContext: BrowserContext;
    let ownerPage: Page;
    let secondContext: BrowserContext;
    let nonOwner: Page;
    let skipReason = '';

    // Contexts are built by hand from `browser`, not taken from the `page` fixture, because that
    // fixture is per-test and cannot live in beforeAll. The owner reuses the stored super-admin
    // session (auth/admin.json, created by the admin-setup project this one depends on); the
    // non-owner is a second super-admin in its own context.
    test.beforeAll(async ({ browser }) => {
        ownerContext = await browser.newContext({ storageState: 'auth/admin.json' });
        ownerPage = await ownerContext.newPage();

        skipReason = await detectSkip(ownerPage);
        if (skipReason !== '') {
            return;
        }

        // The stored admin owns the shared view. Build it once for the whole describe. The reload
        // between the cleanup and the create is load-bearing: the view menu is a single toggle, so
        // a delete that opened it and a create that toggles again on the same page desync into a
        // closed menu. A fresh page is the only reliably-known menu state.
        await openDashboard(ownerPage);
        await deleteViewIfExists(ownerPage, SHARED_VIEW);
        await openDashboard(ownerPage);
        await createView(ownerPage, SHARED_VIEW, true);
        await addWidget(ownerPage, TEST_WIDGET);
        await addWidget(ownerPage, EDITABLE_WIDGET);

        // Explicitly empty storage, not a bare newContext(): the second identity must start signed
        // OUT, and inheriting any stored admin session would make it the owner under another name —
        // the test would then assert a non-owner state on a page that is actually the owner's, and
        // pass while proving nothing. Same guard the passkey ceremony spec uses.
        secondContext = await browser.newContext({
            storageState: { cookies: [], origins: [] },
            // Tall enough that both shared-view cards and a card's opened (fixed-position) menu fit
            // on screen at once; the menu cannot be scrolled to once it is off the viewport.
            viewport: { width: 1440, height: 1600 },
        });
        nonOwner = await signInCeremonyAdmin(secondContext);
    });

    test.beforeEach(() => {
        test.skip(skipReason !== '', skipReason);
    });

    test.afterAll(async () => {
        if (ownerPage && skipReason === '') {
            await openDashboard(ownerPage);
            await deleteViewIfExists(ownerPage, SHARED_VIEW);
        }
        await secondContext?.close();
        await ownerContext?.close();
    });

    /**
     * POSITIVE CONTROL, and it runs first. A non-owner opening the shared view can edit a widget's
     * options and the save is accepted (the shared-view contract: reading a view is not writing
     * it, but a widget already on it is editable by anyone who can see it). This is what proves the
     * second session is authenticated and its clicks land — without it, the disabled-state
     * assertions below cannot be told apart from a dead session.
     */
    test('a non-owner can still edit a widget already on the shared view', async () => {
        await openDashboard(nonOwner);
        await switchToView(nonOwner, SHARED_VIEW);
        await settleDashboard(nonOwner);

        const card = nonOwner.locator(`.nebula-dashboard-card[data-widget-type="${EDITABLE_WIDGET}"]`).first();
        await expect(card).toBeVisible();

        await openCardMenu(nonOwner, card);
        const edit = nonOwner.locator('[data-role="nebula-widget-action"][data-action="edit"]:visible');
        await expect(edit, 'Edit must be offered to a non-owner — the server honours it').toHaveCount(1);
        await edit.click();

        // The declared-options modal is a bare `.nebula-dashboard-modal` carrying a "Save Options"
        // button; it is removed from the DOM on a successful save and left standing (button
        // re-enabled) on a refusal. So its disappearance is the save's own success signal.
        const optionsSave = nonOwner.locator(
            '.nebula-dashboard-modal [data-role="save"]',
            { hasText: 'Save Options' },
        );
        await expect(optionsSave).toBeVisible();

        const field = nonOwner.locator('[data-field="limit"]').first();
        await expect(field).toBeVisible();
        await field.fill('7');
        await optionsSave.click();

        await expect(
            optionsSave,
            'the options modal stayed open, so the non-owner edit was refused — #51 contract broken',
        ).toHaveCount(0, { timeout: 10_000 });
    });

    /**
     * The read-only affordances, each asserted by the control's own state rather than by a click
     * that does nothing. Customize and Add Widget carry `disabled`; Duplicate, Resize and Delete
     * are absent from the card menu (x-show removes them from the DOM); the shared notice is shown.
     */
    test('the shared view offers no layout affordances to a non-owner', async () => {
        await openDashboard(nonOwner);
        await switchToView(nonOwner, SHARED_VIEW);
        await settleDashboard(nonOwner);

        await expect(
            nonOwner.locator('[data-role="nebula-dashboard-customize"]'),
            'Customize Dashboard is offered on a view the admin cannot rearrange',
        ).toBeDisabled();
        await expect(
            nonOwner.locator('[data-role="nebula-dashboard-add-widget"]'),
            'Add Widget is offered on a view the admin cannot add to',
        ).toBeDisabled();
        await expect(
            nonOwner.locator('.nebula-dashboard-shared-note'),
            'the shared-view notice is not shown, so the read-only state is unexplained',
        ).toBeVisible();

        const card = nonOwner.locator(`.nebula-dashboard-card[data-widget-type="${TEST_WIDGET}"]`).first();
        await openCardMenu(nonOwner, card);

        // Present because the server honours them — the one visible (open) menu carries them.
        await expect(nonOwner.locator('[data-role="nebula-widget-action"][data-action="edit"]:visible')).toHaveCount(1);
        await expect(nonOwner.locator('[data-role="nebula-widget-action"][data-action="reload"]:visible')).toHaveCount(1);

        // Absent because the server refuses them. `x-show` removes the node, so count is the test.
        for (const action of ['duplicate', 'resize', 'delete']) {
            await expect(
                nonOwner.locator(`[data-role="nebula-widget-action"][data-action="${action}"]:visible`),
                `${action} is offered on a card the non-owner cannot ${action}`,
            ).toHaveCount(0);
        }
    });

    /**
     * The counter-case, which stops the test above from passing by disabling everything for
     * everyone. On a view the second admin owns, every affordance is back.
     */
    test('the non-owner keeps every affordance on a view they own', async () => {
        await openDashboard(nonOwner);
        await deleteViewIfExists(nonOwner, OWN_VIEW);
        await openDashboard(nonOwner);
        await createView(nonOwner, OWN_VIEW);

        await expect(
            nonOwner.locator('[data-role="nebula-dashboard-add-widget"]'),
            'Add Widget is disabled on the admin’s OWN view — the gate is too wide',
        ).toBeEnabled();
        await expect(nonOwner.locator('.nebula-dashboard-shared-note')).toBeHidden();

        const card = await addWidget(nonOwner, TEST_WIDGET);
        await settleDashboard(nonOwner);
        await openCardMenu(nonOwner, card);
        for (const action of ['edit', 'duplicate', 'delete']) {
            await expect(
                nonOwner.locator(`[data-role="nebula-widget-action"][data-action="${action}"]:visible`),
                `${action} is missing on the admin’s own card`,
            ).toHaveCount(1);
        }

        await deleteViewIfExists(nonOwner, OWN_VIEW);
    });
});
