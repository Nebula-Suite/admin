import { test, expect } from '@playwright/test';
import { totp } from '../support/totp';
import { expectThrough, journeyAdmin, ownUrl, passwordLogin } from '../support/journey';

/**
 * First-login journey of a brand new administrator (#86), TOTP half: password login, then TOTP
 * two-step, then sign in again with a code.
 *
 * Needs Magento_TwoFactorAuth disabled: Nebula's gate only enforces when it is not
 * (AdminTwoStepEnforcement::isTheEnforcer). Excluded from CI like totp-admin.spec.ts, run on a
 * shop with the module off.
 */
test.use({ storageState: { cookies: [], origins: [] } });
test.describe.configure({ mode: 'serial' });

const admin = journeyAdmin('totp');
const TWO_STEP = 'nebulapasskey/totp/index';

test.beforeAll(() => admin.create());
test.afterAll(() => admin.remove());

test.describe('new administrator first login, TOTP', () => {
    test('password login, then TOTP, then sign in with a code', async ({ page }) => {
        await passwordLogin(page, admin);

        await page.goto(await ownUrl(page, TWO_STEP), { waitUntil: 'domcontentloaded' });
        await page.locator('button:has-text("Set up two-step verification")').click();
        await page.waitForLoadState('domcontentloaded');
        const secretLine = page.locator('p', { hasText: 'Cannot scan it?' }).locator('xpath=following-sibling::p[1]');
        const secret = ((await secretLine.textContent()) ?? '').replace(/\s/g, '');
        expect(secret, 'the setup screen did not show a typable secret').not.toBe('');

        await page.fill('#nebula-two-step-code', totp(secret));
        await page.locator('button:has-text("Turn on two-step verification")').click();
        await page.waitForLoadState('domcontentloaded');
        const recovery = await page
            .getByRole('heading', { name: 'Your recovery codes' })
            .locator('xpath=following-sibling::ul[1]/li')
            .allTextContents();
        expect(recovery).toHaveLength(10);

        await page.context().clearCookies();
        await passwordLogin(page, admin);
        await page.goto(await ownUrl(page, 'admin/dashboard'), { waitUntil: 'domcontentloaded' });
        expect(page.url(), 'a fresh session was not challenged').toContain('totp/challenge');

        // The enrolling code spent its window, so the next window's code is the unspent one.
        await page.fill('#nebula-two-step-challenge-code', totp(secret, Math.floor(Date.now() / 1000) + 30));
        await page.locator('button:has-text("Verify")').click();
        await page.waitForLoadState('domcontentloaded');

        await expectThrough(page);
    });
});
