import { test, expect, Page } from '@playwright/test';
import { env, adminUrl } from '../support/env';

/**
 * The phone line on the login pages, and the offer to add a passkey on this device.
 *
 * The sign-in is replaced by the note it leaves in sessionStorage: sign-ins are limited to five a
 * minute per address, which parallel specs would share.
 */

const NOTE = 'nebula-passkey-other-device-admin';
const OFFER = '[data-nebula-passkey-offer]';

/**
 * Gives the browser one simulated authenticator.
 *
 * @param {Page} page
 * @param {'internal' | 'usb'} transport `internal` is this computer's own reader, `usb` a plugged-in key
 * @returns {Promise<void>}
 */
async function attachAuthenticator(page: Page, transport: 'internal' | 'usb'): Promise<void> {
    const client = await page.context().newCDPSession(page);
    await client.send('WebAuthn.enable');
    await client.send('WebAuthn.addVirtualAuthenticator', {
        options: {
            protocol: 'ctap2',
            transport,
            hasResidentKey: true,
            hasUserVerification: true,
            isUserVerified: true,
        },
    });
}

/**
 * Opens the dashboard, with or without the note, and waits until the offer script has decided.
 *
 * @param {Page} page
 * @param {boolean} withNote
 * @returns {Promise<void>}
 */
async function openDashboard(page: Page, withNote: boolean): Promise<void> {
    await page.goto(adminUrl('admin/dashboard'), { waitUntil: 'domcontentloaded' });
    await page.evaluate(([key, set]) => {
        if (set) { sessionStorage.setItem(key as string, String(Date.now())); }
    }, [NOTE, withNote]);
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator(`${OFFER}[data-passkey-bound]`)).toBeAttached();
    await page.evaluate(() => PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable());
}

test.describe('Offer to add a passkey on this device', () => {
    test('is written into a live region that is already on the page', async ({ page }) => {
        await attachAuthenticator(page, 'internal');
        await page.addInitScript(() => {
            const announced: string[] = [];
            (window as unknown as { announced: string[] }).announced = announced;
            new MutationObserver((records) => {
                for (const record of records) {
                    const node = record.target instanceof Element ? record.target : record.target.parentElement;
                    const region = node?.closest('[role="status"]');
                    if (region && !region.closest('[hidden]') && record.addedNodes.length) {
                        announced.push((region.textContent ?? '').trim());
                    }
                }
            }).observe(document, { childList: true, subtree: true });
        });
        await openDashboard(page, true);
        await expect(page.locator(OFFER)).toBeVisible();
        const text = (await page.locator('#nebula-passkey-offer-text').innerText()).trim();
        await expect.poll(() => page.evaluate(() => (window as unknown as { announced: string[] }).announced))
            .toContain(text);
    });

    test('shows once after a sign-in with another device, and stays away after "No, thanks"', async ({ page }) => {
        await attachAuthenticator(page, 'internal');
        await openDashboard(page, true);
        await expect(page.locator(OFFER)).toBeVisible();

        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect(page.locator(`${OFFER}[data-passkey-bound]`)).toBeAttached();
        await expect(page.locator(OFFER)).toBeHidden();

        await openDashboard(page, true);
        await page.locator('[data-passkey-offer-decline]').press('Enter');
        await expect(page.locator(OFFER)).toBeHidden();
        await expect(page.locator('main, [role="main"]').first()).toBeFocused();

        await openDashboard(page, true);
        await expect(page.locator(OFFER)).toBeHidden();
    });

    test('links to My Passkeys', async ({ page }) => {
        await attachAuthenticator(page, 'internal');
        await openDashboard(page, true);
        await page.locator('[data-passkey-offer-accept]').click();
        await expect(page).toHaveURL(/nebulapasskey\/passkey\/index/);
        await expect(page.locator(OFFER)).toHaveCount(0);
    });

    test('stays hidden without a sign-in from another device', async ({ page }) => {
        await attachAuthenticator(page, 'internal');
        await openDashboard(page, false);
        await expect(page.locator(OFFER)).toBeHidden();
    });

    test('stays hidden on a computer that cannot hold a passkey', async ({ page }) => {
        await attachAuthenticator(page, 'usb');
        await openDashboard(page, true);
        await expect(page.locator(OFFER)).toBeHidden();
    });
});

test.describe('Phone line on the login pages', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    test('the login page notes only a sign-in with another device', async ({ page }) => {
        await page.goto(env.adminUrl, { waitUntil: 'domcontentloaded' });
        const notes = await page.evaluate((key) => {
            type Core = { rememberSignIn(credential: object, scope: string): void };
            const core = (window as unknown as { PasskeyCore: Core }).PasskeyCore;
            return ['cross-platform', 'platform', null].map((authenticatorAttachment) => {
                core.rememberSignIn({ authenticatorAttachment }, 'admin');
                return sessionStorage.getItem(key) !== null;
            });
        }, NOTE);
        expect(notes).toEqual([true, false, false]);
    });

    for (const [area, url, button] of [
        ['admin', env.adminUrl, '.nebula-passkey-login button'],
        ['storefront', `${env.baseUrl}/customer/account/login/`, 'form#login-form [data-passkey-submit]'],
    ]) {
        test(`${area}: the button is described by the visible line`, async ({ page }) => {
            await page.goto(url, { waitUntil: 'domcontentloaded' });
            await expect(page.locator(button)).toBeVisible();
            const id = await page.locator(button).getAttribute('aria-describedby');
            await expect(page.locator(`#${id}`)).toBeVisible();
            await expect(page.locator(button)).toHaveAccessibleDescription(/QR code/);
        });

        test(`${area}: a phone does not get the line`, async ({ browser }) => {
            const context = await browser.newContext({
                ignoreHTTPSErrors: true,
                viewport: { width: 390, height: 844 },
                isMobile: true,
                hasTouch: true,
            });
            const page = await context.newPage();
            await page.goto(url, { waitUntil: 'domcontentloaded' });
            await expect(page.locator(button)).toBeVisible();
            const id = await page.locator(button).getAttribute('aria-describedby');
            await expect(page.locator(`#${id}`)).toBeHidden();
            await expect(page.locator(button)).toHaveAccessibleDescription('');
            await context.close();
        });
    }
});
