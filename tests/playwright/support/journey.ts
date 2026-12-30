import { execFileSync } from 'child_process';
import { randomBytes } from 'crypto';
import * as path from 'path';
import { expect, Page } from '@playwright/test';
import { adminUrl, env } from './env';
import { completeTwoStepIfChallenged } from './totp';

const FIXTURE = path.resolve(__dirname, '../fixtures/journey-admin.php');

/**
 * A throwaway administrator for one spec, created and deleted through
 * `fixtures/journey-admin.php` so the shared admins keep their sessions.
 *
 * @param {string} prefix distinguishes specs that may run side by side
 * @param {boolean} [twoStep] gives the user an active Google Authenticator, so sign-in skips the setup screen
 * @returns {{user: string, password: string, totpSecret: string, create: () => void, remove: () => void}}
 */
export function journeyAdmin(prefix: string, twoStep = false) {
    const stamp = Date.now().toString(36);
    const user = `journey_${prefix}_${stamp}`;
    const password = `Journey-${stamp}-Aa1!`;
    const totpSecret = twoStep
        ? Array.from(randomBytes(32), (byte) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[byte % 32]).join('')
        : '';
    const run = (action: 'create' | 'delete'): void => {
        execFileSync('php', [FIXTURE, action, user], {
            env: { ...process.env, NEBULA_JOURNEY_PASSWORD: password, NEBULA_JOURNEY_TOTP_SECRET: totpSecret },
            stdio: 'pipe',
        });
    };

    return { user, password, totpSecret, create: () => run('create'), remove: () => run('delete') };
}

/**
 * Signs in with the password form, and answers the two-step challenge when the user has a secret.
 *
 * @param {Page} page
 * @param {{user: string, password: string, totpSecret?: string}} admin
 * @returns {Promise<void>}
 */
export async function passwordLogin(
    page: Page,
    admin: { user: string; password: string; totpSecret?: string },
): Promise<void> {
    await page.goto(env.adminUrl, { waitUntil: 'domcontentloaded' });
    await page.fill('#username', admin.user);
    await page.fill('#login', admin.password);
    await page.locator('button.action-login, button[type="submit"]').first().click();
    await page.waitForLoadState('domcontentloaded');
    await completeTwoStepIfChallenged(page, admin.totpSecret ?? '');
}

/**
 * The URL of an admin route for the session that is signed in on this page. The shared admin's
 * secret keys are wrong for the journey user, and a wrong key lands on the Dashboard with a 200.
 *
 * @param {Page} page an admin page of the signed-in journey user
 * @param {string} route
 * @returns {Promise<string>}
 */
export async function ownUrl(page: Page, route: string): Promise<string> {
    const formKey = await page.evaluate(() => (window as unknown as { FORM_KEY?: string }).FORM_KEY ?? '');

    return adminUrl(route, formKey);
}

/**
 * The dashboard and one grid must both answer where they were asked, with no redirect to a setup
 * or challenge screen and no silent fall back to the Dashboard.
 *
 * @param {Page} page
 * @returns {Promise<void>}
 */
export async function expectThrough(page: Page): Promise<void> {
    for (const route of ['admin/dashboard', env.gridRoute]) {
        const response = await page.goto(await ownUrl(page, route), { waitUntil: 'domcontentloaded' });
        expect(response?.status() ?? 0, `${route} did not answer 200`).toBeLessThan(400);
        expect(page.url(), `${route} redirected to a setup or challenge screen`).not.toMatch(
            /\/tfa\/|totp\/challenge|totp\/index/,
        );
        expect(page.url(), `${route} landed elsewhere`).toContain(route.replace(/^\/|\/$/g, '').split('/').slice(0, 2).join('/'));
        await expect(page.locator('#username')).toHaveCount(0);
    }
}
