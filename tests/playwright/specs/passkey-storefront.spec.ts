import { test, expect, Page } from '@playwright/test';

/**
 * Render tests for the two STOREFRONT surfaces `nebula/module-passkey` adds.
 *
 * Its own project state: everything here runs signed out or signed in as a CUSTOMER, and the
 * `chromium` project reuses a stored super-admin session. Inheriting that would put an admin cookie
 * on storefront requests, which proves nothing about either area.
 *
 * The oracles are landmarks and computed styles, not status codes. The admin half of this module
 * shipped with 28 CSS classes that no stylesheet emitted and returned 200 throughout; the
 * storefront half is riskier still, because it is theme neutral by necessity (this install is Luma,
 * the next may not be) and therefore leans on classes it does not own.
 */

const CUSTOMER_EMAIL = 'passkey_pw@qa.seed.test';
const CUSTOMER_PASSWORD = 'Playwright123!';

test.use({ storageState: { cookies: [], origins: [] } });

async function signIn(page: Page): Promise<void> {
    await page.goto('/customer/account/login/', { waitUntil: 'domcontentloaded' });

    // Addressed by form field NAME, not by id. Luma renders its authentication popup on every page,
    // and that popup contains a second, permanently hidden `#pass`; `page.fill('#pass')` takes the
    // first match in the DOM, which is the invisible one, and waits thirty seconds for it.
    await page.fill('[name="login[username]"]', CUSTOMER_EMAIL);
    await page.fill('[name="login[password]"]', CUSTOMER_PASSWORD);

    // Submitted through the form the fields belong to, not through a button id. This used to click
    // `#send2`, which is Luma's id for the login submit and exists on no other theme — under NFT
    // the button carries no id at all, so every signed-in test in this file timed out waiting for a
    // selector that was never going to appear. The failure looked like five product bugs and was
    // one harness assumption. `#login-form` is Magento's own id, set in the core template both
    // themes descend from, and `button[type=submit]` inside it is the control regardless of chrome.
    const form = page.locator('form#login-form').filter({
        has: page.locator('[name="login[username]"]'),
    });
    await Promise.all([
        // NOT /customer\/account/. A failed sign-in lands back on
        // `customer/account/login/referer/...`, which matches that pattern happily — so a login
        // that did not happen looked like one that did, and the test went on to time out on some
        // selector forty lines later with no hint that it was never signed in. Excluding `login`
        // is what makes the failure say what it is.
        page.waitForURL(/customer\/account\/(?!login)/, { timeout: 30_000 }),
        form.locator('button[type="submit"], input[type="submit"]').first().click(),
    ]);

    await expect(page, 'Sign-in did not take: still on the login page.')
        .not.toHaveURL(/customer\/account\/login/);
}

test.describe('Nebula Passkey: the storefront sign-in affordance', () => {
    /**
     * The control for everything below it. If the module broke the login form itself, every other
     * assertion here would fail for a reason that has nothing to do with passkeys, and this is what
     * says which of the two happened.
     */
    test('the ordinary password form still works', async ({ page }) => {
        await signIn(page);

        await expect(page).toHaveURL(/customer\/account/);
    });

    test('the login page offers passkey sign-in', async ({ page }) => {
        const errors: string[] = [];
        page.on('pageerror', (e) => errors.push(e.message));

        await page.goto('/customer/account/login/', { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(1200);

        expect(errors, `Uncaught JS on the login page:\n${errors.join('\n')}`).toHaveLength(0);
        await expect(page.locator('[data-nebula-passkey-login]')).toHaveCount(1);
        await expect(page.locator('[data-passkey-submit]')).toContainText('passkey');
    });

    /**
     * The progressive-enhancement contract, and the reason the markup ships with a hiding class
     * rather than being rendered visible. Chromium supports WebAuthn, so the script must have
     * removed it; a browser without WebAuthn, or a page served over plain HTTP, keeps it hidden and
     * the customer sees only the password form.
     *
     * This is also what fails if `passkey-login.js` did not load at all, which on a storefront is a
     * static-content problem that no PHP gate can see.
     */
    test('the passkey button is revealed once the browser proves it can do WebAuthn', async ({ page }) => {
        await page.goto('/customer/account/login/', { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(1200);

        await expect(page.locator('[data-nebula-passkey-login]')).toBeVisible();
    });
});

test.describe('Nebula Passkey: the customer account page', () => {
    /**
     * Serial, because every test below signs in as the SAME customer in its own fresh context, and
     * four of those landing on Magento at once is a race it loses: one worker's session comes back
     * signed out and that test fails on whatever selector it looks for first. Measured on
     * 2026-08-14 — the same nine tests pass every time at `--workers=1` and drop one or two at the
     * default worker count, with the casualty moving between runs.
     *
     * Serialising is the right call for THIS file rather than a finding about Magento: concurrent
     * sign-ins by one customer from several browsers is a real scenario, but it is not what these
     * tests are about, and a flake here would be read as a passkey bug.
     */
    test.describe.configure({ mode: 'serial' });

    /**
     * The page is behind Magento's customer authentication, which is what `AccountInterface` on the
     * controller buys. A guest reaching it would see an empty list rather than a redirect, and on a
     * shared browser that is the shape of a session-handling bug.
     */
    test('a guest is redirected to the login page', async ({ page }) => {
        const response = await page.goto('/passkey/account_passkey/', {
            waitUntil: 'domcontentloaded',
        });

        expect(response?.status()).toBe(200);
        await expect(page).toHaveURL(/customer\/account\/login/);
    });

    test('a signed-in customer sees the manager and its empty state', async ({ page }) => {
        const errors: string[] = [];
        page.on('pageerror', (e) => errors.push(e.message));

        await signIn(page);
        await page.goto('/passkey/account_passkey/', { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(1200);

        expect(errors, `Uncaught JS on the account page:\n${errors.join('\n')}`).toHaveLength(0);
        await expect(page.locator('[data-nebula-passkey-account]')).toHaveCount(1);
        await expect(page.locator('[data-passkey-empty]')).toBeVisible();
        await expect(page.locator('[data-passkey-table]')).toBeHidden();
    });

    /**
     * The account sidebar is how anyone finds this page. A link that renders but points at the
     * wrong route, or does not render at all, makes the whole feature unreachable while every other
     * test here still passes.
     */
    test('the account sidebar links to it', async ({ page }) => {
        await signIn(page);
        await page.goto('/customer/account/', { waitUntil: 'domcontentloaded' });

        // `.sidebar-main`, not `.block-collapsible-nav`. The latter is Luma's collapsible account
        // nav specifically; the former is the container Magento's own 2columns-left page layout
        // emits, so it is there on any theme that uses the standard account shell.
        const link = page.locator('.sidebar-main a', { hasText: 'My Passkeys' });
        await expect(link).toHaveCount(1);
        await expect(link).toHaveAttribute('href', /passkey\/account_passkey/);
    });

    /**
     * The stylesheet has to reach the page or every layout rule in it is inert. Observed as a
     * computed value only this file sets, rather than by looking for a `<link>` tag, because a tag
     * that 404s is still a tag.
     */
    test('the package stylesheet is loaded', async ({ page }) => {
        await signIn(page);
        await page.goto('/passkey/account_passkey/', { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(800);

        const border = await page
            .locator('[data-passkey-empty]')
            .evaluate((el) => getComputedStyle(el).borderStyle);

        expect(border, 'The empty state has no dashed border, so module.css never loaded.')
            .toContain('dashed');
    });

    /**
     * `Add a passkey` is the page's only real action. It leans on Luma's `.action.primary`, which
     * this module does not own, so the assertion is on the computed background rather than on the
     * class attribute: a class that matches no rule is exactly the failure the admin half shipped
     * with, and `toHaveClass` cannot see it.
     */
    test('the Add button is styled by the theme', async ({ page }) => {
        await signIn(page);
        await page.goto('/passkey/account_passkey/', { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(800);

        const button = page.locator('[data-passkey-add]');
        await expect(button).toBeVisible();

        const background = await button.evaluate((el) => getComputedStyle(el).backgroundColor);
        expect(background, 'The Add button has no background, so .action.primary matched no rule.')
            .not.toBe('rgba(0, 0, 0, 0)');
    });
});
