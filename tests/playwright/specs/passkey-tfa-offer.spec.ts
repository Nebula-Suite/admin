import { test, expect, Page, CDPSession } from '@playwright/test';
import { journeyAdmin, passwordLogin } from '../support/journey';

/**
 * The offer to add a passkey on this device, after the second sign-in step.
 *
 * Needs Magento_TwoFactorAuth enabled with `twofactorauth/general/force_providers` set to
 * `nebula_passkey`. The CI shop forces Google for its shared admin, so this is excluded there.
 */
test.use({ storageState: { cookies: [], origins: [] } });

const OFFER = '[data-nebula-passkey-offer]';

/**
 * Adds one simulated authenticator. `usb` stands in for a phone: the browser reports both as
 * `cross-platform`. `internal` is this computer's own reader.
 *
 * @param {CDPSession} client
 * @param {'internal' | 'usb'} transport
 * @returns {Promise<void>}
 */
async function addAuthenticator(client: CDPSession, transport: 'internal' | 'usb'): Promise<void> {
    await client.send('WebAuthn.addVirtualAuthenticator', {
        options: {
            protocol: 'ctap2',
            transport,
            hasResidentKey: true,
            hasUserVerification: true,
            isUserVerified: true,
            automaticPresenceSimulation: true,
        },
    });
}

/**
 * Registers a passkey as the second step, signs out and signs in again with password and passkey.
 *
 * @param {Page} page
 * @param {ReturnType<typeof journeyAdmin>} admin
 * @param {'internal' | 'usb'} transport where the passkey lives
 * @returns {Promise<void>}
 */
async function signInTwice(page: Page, admin: ReturnType<typeof journeyAdmin>, transport: 'internal' | 'usb'): Promise<void> {
    const client = await page.context().newCDPSession(page);
    await client.send('WebAuthn.enable');
    await addAuthenticator(client, transport);

    await passwordLogin(page, admin);
    await page.getByRole('link', { name: 'Set up now' }).click();
    await page.getByRole('link', { name: /^Passkey/ }).click();
    await page.getByRole('button', { name: 'Create passkey' }).click();
    await expect(page).not.toHaveURL(/\/tfa\//, { timeout: 30_000 });
    await expect(page.locator(OFFER), 'setting up is not a sign-in').toBeHidden();

    await page.context().clearCookies();
    if (transport === 'usb') {
        await addAuthenticator(client, 'internal');
    }
    await passwordLogin(page, admin);
    await expect(page).not.toHaveURL(/\/tfa\//, { timeout: 30_000 });
    await expect(page.locator(`${OFFER}[data-passkey-bound]`)).toBeAttached();
    await page.evaluate(() => PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable());
}

for (const [title, transport, offered] of [
    ['a passkey from another device gets the offer', 'usb', true],
    ['a passkey on this device gets no offer', 'internal', false],
] as const) {
    test.describe(title, () => {
        const admin = journeyAdmin(`tfa_${transport}`);

        test.beforeAll(() => admin.create());
        test.afterAll(() => admin.remove());

        test('after password and passkey', async ({ page }) => {
            await signInTwice(page, admin, transport);
            await expect(page.locator(OFFER)).toBeVisible({ visible: offered });
        });
    });
}
