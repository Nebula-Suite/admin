import { test, expect, Page, CDPSession } from '@playwright/test';
import { env } from '../support/env';
import { expectThrough, journeyAdmin, ownUrl, passwordLogin } from '../support/journey';

/**
 * First-login journey of a brand new administrator (#86): password login first, then a passkey.
 * After setup the user signs out, signs back in with the passkey, and must reach the dashboard and
 * one grid with no setup redirect.
 *
 * Runs with Magento_TwoFactorAuth enabled, as on the CI shop. The TOTP half needs it disabled and
 * lives in admin-first-login-totp.spec.ts.
 */
test.use({ storageState: { cookies: [], origins: [] } });
test.describe.configure({ mode: 'serial' });

const admin = journeyAdmin('pk');
const PASSKEYS = 'nebulapasskey/passkey/index';

/**
 * Attaches a Chromium virtual authenticator, so no real device is involved.
 *
 * @param {Page} page
 * @returns {Promise<{client: CDPSession, id: string}>}
 */
async function virtualAuthenticator(page: Page): Promise<{ client: CDPSession; id: string }> {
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

test.beforeAll(() => admin.create());
test.afterAll(() => admin.remove());

test.describe('new administrator first login', () => {
    test('password login, then a passkey, then sign in with the passkey', async ({ page }) => {
        const { client, id } = await virtualAuthenticator(page);

        await passwordLogin(page, admin);
        await expect(page.locator('#username')).toHaveCount(0);

        await page.goto(await ownUrl(page, PASSKEYS), { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(800);
        await page.locator('.nebula-passkey').getByRole('button', { name: 'Add Passkey' }).click();
        await page.locator('#nebula-prompt-input').fill('Journey virtual key');
        await page.locator('#nebula-prompt-dialog [type=submit]').click();
        await expect(page.locator('.nebula-passkey').getByRole('table')).toBeVisible({ timeout: 20_000 });
        const { credentials } = await client.send('WebAuthn.getCredentials', { authenticatorId: id });
        expect(credentials, 'the authenticator holds the new credential').toHaveLength(1);

        await page.goto(await ownUrl(page, 'admin/auth/logout'), { waitUntil: 'domcontentloaded' });
        await page.goto(env.adminUrl, { waitUntil: 'domcontentloaded' });
        await expect(page.locator('.nebula-passkey-login')).toBeVisible();
        await page.fill('#username', admin.user);
        await page.click('.nebula-passkey-login .nebula-btn');
        await expect(page.locator('#username')).toHaveCount(0, { timeout: 30_000 });

        await expectThrough(page);

        await page.goto(await ownUrl(page, PASSKEYS), { waitUntil: 'domcontentloaded' });
        await page.locator('.nebula-passkey').getByRole('button', { name: 'Delete', exact: true }).click();
        await page.locator('#nebula-confirm-dialog [data-nebula-confirm-confirm]').click();
        await expect(page.getByText('No passkeys registered yet.')).toBeVisible({ timeout: 15_000 });
    });
});
