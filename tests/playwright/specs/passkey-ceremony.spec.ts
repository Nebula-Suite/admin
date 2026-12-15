import { test, expect, Page, CDPSession } from '@playwright/test';
import { env, adminUrl } from '../support/env';

/**
 * The passkey ceremonies, end to end, against a virtual authenticator.
 *
 * Everything else written for this module renders a page and asserts what is on it. That found real
 * defects, and it cannot find the one that matters most: whether a passkey actually signs anybody
 * in. This module shipped with `check()` called using a named argument that matches no parameter,
 * which is a PHP Error thrown before any verification happens, and every render test passed
 * throughout because the login page draws the same either way.
 *
 * Chrome DevTools Protocol supplies a software authenticator, so `navigator.credentials.create()`
 * and `.get()` complete without hardware and without a human touching a sensor. That turns
 * "registration and sign-in work" from something argued about into something asserted.
 *
 * What these tests exercise that nothing else does:
 *
 *   - the attestation is verified and a credential row is written,
 *   - the assertion is verified against that row and a session is granted,
 *   - the relying party the server derived matches the origin the browser signed for, which is the
 *     whole point of taking it out of the `Host` header,
 *   - the challenge survives one round trip and is consumed,
 *   - the storefront's form key requirement is satisfied by the page's own JavaScript.
 *
 * A NOTE ON WHAT THIS INSTALL CANNOT SHOW. The admin and the storefront share a host here, so the
 * two relying parties resolve to the same string and a credential enrolled on one would satisfy the
 * other. That is a property of this install's configuration, not of the code, and it is why the
 * separation is asserted in a unit test against the config paths rather than here.
 */

/**
 * Its own customer, not the one passkey-storefront.spec.ts uses.
 *
 * These two files run in parallel and both touch the storefront passkey list. Sharing an account
 * meant this file's enrolment was briefly visible to the other file's "no passkeys registered"
 * assertion, which failed roughly whenever the two happened to overlap. A fixture per spec is the
 * fix; serialising across files would slow everything down to solve a naming problem.
 */
const CUSTOMER_EMAIL = 'passkey_ceremony@qa.seed.test';
const CUSTOMER_PASSWORD = 'Playwright123!';

/**
 * A platform authenticator that approves everything.
 *
 * `isUserVerified` and `automaticPresenceSimulation` are what remove the human: without them the
 * ceremony waits for a gesture that never arrives and the test times out rather than failing.
 * `hasResidentKey` matters because the sign-in flow offers a discoverable credential when the login
 * form has no username in it.
 */
async function attachAuthenticator(page: Page): Promise<{ client: CDPSession; id: string }> {
    const client = await page.context().newCDPSession(page);
    await client.send('WebAuthn.enable');

    const { authenticatorId } = await client.send('WebAuthn.addVirtualAuthenticator', {
        options: {
            protocol: 'ctap2',
            transport: 'internal',
            hasResidentKey: true,
            hasUserVerification: true,
            isUserVerified: true,
            automaticPresenceSimulation: true,
        },
    });

    return { client, id: authenticatorId };
}

/** How many credentials the authenticator is holding. The browser's side of the ledger. */
async function credentialCount(client: CDPSession, authenticatorId: string): Promise<number> {
    const { credentials } = await client.send('WebAuthn.getCredentials', { authenticatorId });
    return credentials.length;
}

test.describe('Admin passkey, registered and then used', () => {
    /**
     * Signed out to begin with, unlike every other admin spec. The `chromium` project reuses a
     * stored super-admin session, and this test has to see the login form twice: once to enrol
     * from an authenticated page, and once to come back with nothing but the authenticator.
     *
     * It also signs in as its OWN admin, `env.ceremonyAdminUser`, and not the shared one. Magento's
     * default `admin/security/admin_account_sharing = 0` terminates a user's other sessions when
     * that user signs in again, so signing in here as the shared admin killed the stored session
     * every later admin spec reuses. The suite was green when this spec ran alone and red from this
     * point on when it did not, which is the most misleading shape a failure has.
     */
    test.use({ storageState: { cookies: [], origins: [] } });

    test('an administrator can enrol an authenticator and sign in with it', async ({ page }) => {
        const consoleErrors: string[] = [];
        page.on('pageerror', (e) => consoleErrors.push(e.message));

        const { client, id } = await attachAuthenticator(page);

        // Registration has to happen from an authenticated session, so this starts with a password
        // login. That is also the control: if the password path were broken, the failure would look
        // like a passkey failure without it.
        await page.goto(env.adminUrl);
        await page.fill('#username', env.ceremonyAdminUser);
        await page.fill('#login', env.ceremonyAdminPassword);
        await page.click('button.action-login, button[type="submit"]');
        await page.waitForURL('**/admin/**');

        await page.goto(adminUrl('nebulapasskey/passkey/index'), { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(800);

        // The page asks for a label with window.prompt before it starts the ceremony.
        await page.evaluate(() => {
            window.prompt = () => 'Playwright virtual key';
        });

        expect(await credentialCount(client, id), 'the authenticator starts empty').toBe(0);

        await page.click('.nebula-passkey__header .nebula-btn--primary');
        await expect(page.locator('.nebula-passkey__table')).toBeVisible({ timeout: 20_000 });

        // Both ledgers agree: the browser holds a credential and the server rendered a row for it.
        expect(await credentialCount(client, id), 'the authenticator holds the new credential').toBe(1);
        await expect(page.locator('.nebula-passkey__name')).toContainText('Playwright virtual key');
        expect(consoleErrors, `Uncaught JS during registration:\n${consoleErrors.join('\n')}`)
            .toHaveLength(0);

        // Now the half that could never have worked. Sign out, and come back with the passkey only.
        await page.goto(adminUrl('admin/auth/logout'), { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(500);

        await page.goto(env.adminUrl, { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(1000);
        await expect(page.locator('.nebula-passkey-login')).toBeVisible();

        await page.fill('#username', env.ceremonyAdminUser);
        await page.click('.nebula-passkey-login .nebula-btn');

        // The assertion verified, the account guard admitted the user, and a session was granted.
        await page.waitForURL('**/admin/**', { timeout: 30_000 });
        await expect(page.locator('#username')).toHaveCount(0);

        // Clean up: this install is shared with every other spec, and a leftover credential would
        // make the "no passkeys registered" assertions in passkey-admin-routes.spec.ts fail.
        await page.goto(adminUrl('nebulapasskey/passkey/index'), { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(800);
        page.once('dialog', (dialog) => dialog.accept());
        await page.click('.nebula-passkey__action--danger');
        await expect(page.locator('.nebula-passkey__empty')).toBeVisible({ timeout: 15_000 });
    });
});

test.describe('Storefront passkey, registered and then used', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    test('a customer can enrol an authenticator and sign in with it', async ({ page }) => {
        const consoleErrors: string[] = [];
        page.on('pageerror', (e) => consoleErrors.push(e.message));

        const { client, id } = await attachAuthenticator(page);

        await page.goto(`${env.baseUrl}/customer/account/login/`, { waitUntil: 'domcontentloaded' });
        await page.fill('[name="login[username]"]', CUSTOMER_EMAIL);
        await page.fill('[name="login[password]"]', CUSTOMER_PASSWORD);
        // Submitted through the form, not through `#send2` — that is Luma's id for the login
        // submit and exists on no other theme, so this timed out on an NFT storefront.
        await Promise.all([
            page.waitForURL(/customer\/account\/(?!login)/, { timeout: 30_000 }),
            page
                .locator('form#login-form')
                .locator('button[type="submit"], input[type="submit"]')
                .first()
                .click(),
        ]);

        await page.goto(`${env.baseUrl}/passkey/account_passkey/`, { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(800);
        await page.evaluate(() => {
            window.prompt = () => 'Playwright virtual key';
        });

        expect(await credentialCount(client, id)).toBe(0);

        await page.click('[data-passkey-add]');
        await expect(page.locator('[data-passkey-table]')).toBeVisible({ timeout: 20_000 });

        // This one also proves the form key reached the endpoint. Storefront POSTs are validated
        // whatever `admin/security/use_form_key` says, so a missing form key would 401 here.
        expect(await credentialCount(client, id)).toBe(1);
        await expect(page.locator('[data-passkey-rows]')).toContainText('Playwright virtual key');
        expect(consoleErrors, `Uncaught JS during registration:\n${consoleErrors.join('\n')}`)
            .toHaveLength(0);

        await page.goto(`${env.baseUrl}/customer/account/logout/`, { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(1500);

        await page.goto(`${env.baseUrl}/customer/account/login/`, { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(1000);
        await expect(page.locator('[data-nebula-passkey-login]')).toBeVisible();

        await page.fill('[name="login[username]"]', CUSTOMER_EMAIL);
        await page.click('[data-passkey-submit]');

        await page.waitForURL(/customer\/account/, { timeout: 30_000 });
        await expect(page.locator('[name="login[password]"]')).toHaveCount(0);

        // Clean up, same reason as the admin case.
        await page.goto(`${env.baseUrl}/passkey/account_passkey/`, { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(800);
        page.once('dialog', (dialog) => dialog.accept());
        await page.click('[data-passkey-rows] .nebula-passkey-account-action >> nth=1');
        await expect(page.locator('[data-passkey-empty]')).toBeVisible({ timeout: 15_000 });
    });
});
