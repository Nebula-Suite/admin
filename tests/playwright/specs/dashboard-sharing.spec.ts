import { test, expect, Page, BrowserContext } from '@playwright/test';
import { env } from '../support/env';
import { adminUrl } from '../support/env';
import { totp } from '../support/totp';

/**
 * Sharing a dashboard workspace needs two identities: the owner, and an admin it is shared with.
 * Ownership is per admin user id, so the second identity is the throwaway super-admin the passkey
 * ceremony uses (`env.ceremonyAdminUser`), signed into its own empty context.
 *
 * What a non-owner gets on a shared workspace: it opens and reads, a card offers Full screen and
 * Reload only (Edit, Duplicate and Delete are removed from the DOM), the Access button is hidden,
 * and Arrange is enabled but copies the workspace to "<name> (copy)", which the admin then owns.
 *
 * Nearly every assertion is that a control is absent or in a given state. A click that silently
 * misses is indistinguishable from an inert control, so state is read, never inferred from
 * "nothing happened". The first test is the positive control: it proves the second session is
 * real and its clicks land, so the later absence assertions mean something.
 */

const DASHBOARD_ROUTE = 'admin/dashboard';

const SHARED_WORKSPACE = 'PW Shared Workspace';
const TEST_WIDGET = 'sales_overview';

async function openDashboard(page: Page): Promise<void> {
    await page.goto(adminUrl(DASHBOARD_ROUTE), { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.nebula-dashboard')).toBeVisible({ timeout: 15000 });
}

/** Wait until cards stop loading, so a card menu click does not race a reflow. */
async function settleDashboard(page: Page): Promise<void> {
    await page.waitForLoadState('networkidle').catch(() => { /* a polling widget never idles */ });
    await expect(page.locator('.nebula-dashboard-card--loading')).toHaveCount(0, { timeout: 15000 });
}

/** Why the served dashboard cannot be tested, or '' when it can. */
async function detectSkip(page: Page): Promise<string> {
    await page.goto(adminUrl(DASHBOARD_ROUTE), { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(1200);
    if ((await page.locator('.nebula-dashboard').count()) === 0) {
        return 'The stock dashboard is showing, so Nebula Pro is not installed on this shop.';
    }
    if ((await page.locator('[data-role="nebula-dashboard-workspace-toggle"]').count()) === 0) {
        return 'This dashboard predates workspaces; sharing is not present to test.';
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

/** Create a workspace through the switcher and leave it active. */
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

/** Delete every workspace whose name contains the text. Best effort; never throws. */
async function deleteWorkspacesMatching(page: Page, text: string): Promise<void> {
    try {
        for (let i = 0; i < 5; i++) {
            await openDashboard(page);
            await page.locator('[data-role="nebula-dashboard-workspace-toggle"]').click();
            const item = page.locator('.nebula-dashboard-workspaces__item', { hasText: text }).first();
            if ((await item.count()) === 0) {
                return;
            }
            await item.hover();
            await item.locator('.nebula-dashboard-workspaces__actions .nebula-dashboard-workspaces__action--danger')
                .first().click();
            await Promise.all([
                page.waitForLoadState('domcontentloaded'),
                item.locator('.nebula-dashboard-workspaces__confirm .nebula-dashboard-workspaces__action--danger')
                    .first().click(),
            ]);
        }
    } catch {
        // A failed test can leave the menu in any state; the next open starts from a fresh page.
    }
}

/** Enter Arrange mode; Add widget, Save and Cancel live in its dock. */
async function arrange(page: Page): Promise<void> {
    await page.locator('[data-role="nebula-dashboard-customize"]').click();
    await expect(page.locator('[data-role="nebula-dashboard-dock"]')).toBeVisible({ timeout: 15000 });
}

/** Add a widget from the picker (Arrange mode) and return its card. */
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

/** Persist Arrange mode; the dock closes once the save lands. */
async function saveChanges(page: Page): Promise<void> {
    const save = page.locator('[data-role="nebula-dashboard-save"]');
    await expect(save).toBeEnabled();
    await save.click();
    await expect(page.locator('[data-role="nebula-dashboard-dock"]')).toBeHidden({ timeout: 15000 });
}

/** Give every admin access to the active workspace through the Access sheet. */
async function shareWithAllAdmins(page: Page): Promise<void> {
    await page.locator('[data-role="nebula-dashboard-access"]').click();
    const sheet = page.locator('[data-role="nebula-dashboard-access-sheet"]');
    await expect(sheet).toBeVisible();
    await sheet.locator('#nebula-access-choice').selectOption({ label: 'All admins' });
    await sheet.getByRole('button', { name: 'Give access' }).click();
    await Promise.all([
        page.waitForResponse((r) => r.request().method() === 'POST' && r.ok()),
        sheet.getByRole('button', { name: 'Save access' }).click(),
    ]);
}

/** Switch the active workspace to the named one. Switching reloads the page. */
async function switchToWorkspace(page: Page, name: string): Promise<void> {
    await page.locator('[data-role="nebula-dashboard-workspace-toggle"]').click();
    await page.locator('.nebula-dashboard-workspaces__item', { hasText: name })
        .first().locator('.nebula-dashboard-workspaces__select').click();
    await expect(page.locator('.nebula-dashboard-workspaces__name')).toHaveText(name);
}

/** Open a card's action menu and return once an item is visible; retried because the handler attaches late. */
async function openCardMenu(page: Page, card: ReturnType<Page['locator']>): Promise<void> {
    const toggle = card.locator('[data-role="nebula-widget-menu-toggle"]');
    await expect(toggle).toBeVisible();
    await card.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await expect(async () => {
        if ((await page.locator('[data-role="nebula-widget-action"][data-action="reload"]:visible').count()) === 0) {
            await toggle.click();
        }
        await expect(
            page.locator('[data-role="nebula-widget-action"][data-action="reload"]:visible'),
        ).toHaveCount(1, { timeout: 1000 });
    }).toPass({ timeout: 10_000 });
}

test.describe.serial('Nebula Pro dashboard sharing', () => {
    let ownerContext: BrowserContext;
    let ownerPage: Page;
    let secondContext: BrowserContext;
    let nonOwner: Page;
    let skipReason = '';

    test.beforeAll(async ({ browser }) => {
        ownerContext = await browser.newContext({ storageState: 'auth/admin.json' });
        ownerPage = await ownerContext.newPage();

        skipReason = await detectSkip(ownerPage);
        if (skipReason !== '') {
            return;
        }

        await deleteWorkspacesMatching(ownerPage, SHARED_WORKSPACE);
        await openDashboard(ownerPage);
        await createWorkspace(ownerPage, SHARED_WORKSPACE);
        await arrange(ownerPage);
        await addWidget(ownerPage, TEST_WIDGET);
        await saveChanges(ownerPage);
        await shareWithAllAdmins(ownerPage);

        // Explicitly empty storage: inheriting a stored admin session would make this the owner
        // under another name and the absence assertions would prove nothing.
        secondContext = await browser.newContext({
            storageState: { cookies: [], origins: [] },
            viewport: { width: 1440, height: 1200 },
        });
        nonOwner = await signInCeremonyAdmin(secondContext);
        await deleteWorkspacesMatching(nonOwner, SHARED_WORKSPACE);
    });

    test.beforeEach(() => {
        test.skip(skipReason !== '', skipReason);
    });

    test.afterAll(async () => {
        if (skipReason === '') {
            if (nonOwner) {
                await deleteWorkspacesMatching(nonOwner, SHARED_WORKSPACE);
            }
            if (ownerPage) {
                await deleteWorkspacesMatching(ownerPage, SHARED_WORKSPACE);
            }
        }
        await secondContext?.close();
        await ownerContext?.close();
    });

    /** Positive control: the second session is real, and a shared workspace opens for it. */
    test('a non-owner can open a workspace shared with all admins', async () => {
        await openDashboard(nonOwner);
        await switchToWorkspace(nonOwner, SHARED_WORKSPACE);
        await settleDashboard(nonOwner);

        await expect(
            nonOwner.locator(`.nebula-dashboard-card[data-widget-type="${TEST_WIDGET}"]`).first(),
            'the shared workspace did not show its widget to the second admin',
        ).toBeVisible();
        await expect(nonOwner.locator('.nebula-dashboard-shared-note')).toBeVisible();
    });

    test('a shared workspace offers a non-owner reading controls only', async () => {
        await openDashboard(nonOwner);
        await switchToWorkspace(nonOwner, SHARED_WORKSPACE);
        await settleDashboard(nonOwner);

        await expect(
            nonOwner.locator('[data-role="nebula-dashboard-access"]'),
            'Access is offered to an admin who does not own the workspace',
        ).toBeHidden();

        const card = nonOwner.locator(`.nebula-dashboard-card[data-widget-type="${TEST_WIDGET}"]`).first();
        await openCardMenu(nonOwner, card);

        await expect(nonOwner.locator('[data-role="nebula-widget-action"][data-action="reload"]:visible')).toHaveCount(1);
        for (const action of ['edit', 'duplicate', 'delete']) {
            await expect(
                nonOwner.locator(`[data-role="nebula-widget-action"][data-action="${action}"]:visible`),
                `${action} is offered on a card the non-owner cannot ${action}`,
            ).toHaveCount(0);
        }
    });

    test('Arrange on a shared workspace copies it, and the copy is the admin\'s own', async () => {
        await openDashboard(nonOwner);
        await switchToWorkspace(nonOwner, SHARED_WORKSPACE);
        await settleDashboard(nonOwner);

        const customize = nonOwner.locator('[data-role="nebula-dashboard-customize"]');
        await expect(customize, 'Arrange must stay enabled so a non-owner can copy to arrange').toBeEnabled();
        await customize.click();

        await expect(nonOwner.locator('.nebula-dashboard-workspaces__name'))
            .toHaveText(new RegExp(`${SHARED_WORKSPACE}.*copy`, 'i'), { timeout: 20_000 });
        await expect(nonOwner.locator('[data-role="nebula-dashboard-dock"]')).toBeVisible({ timeout: 20_000 });
        await expect(nonOwner.locator('.nebula-dashboard-shared-note')).toBeHidden();

        await expect(
            nonOwner.locator('[data-role="nebula-dashboard-add-widget"]'),
            'Add widget is disabled on the admin\'s own copy',
        ).toBeEnabled();
        await nonOwner.locator('[data-role="nebula-dashboard-cancel"]').click();
        await expect(nonOwner.locator('[data-role="nebula-dashboard-dock"]')).toBeHidden({ timeout: 15000 });
    });
});
