import { test as setup, expect, type Page } from '@playwright/test';
import * as path from 'path';
import { env } from '../support/env';
import { completeTwoStepIfChallenged } from '../support/totp';
import {
    deriveSecretKeys, splitKeyedAdminUrl, writeAdminSession,
} from '../support/admin-secret-key';

const adminFile = path.resolve(__dirname, '../auth/admin.json');

/**
 * Logs into the Magento admin once and persists the session so the rest of the
 * suite runs authenticated. Field ids (#username / #login) are stable across
 * Magento 2.4.x and Mage-OS — Nebula restyles but does not rename them.
 */
setup('authenticate as admin', async ({ page }) => {
    await page.goto(env.adminUrl, { timeout: 30_000 });
    await page.fill('#username', env.adminUser);
    await page.fill('#login', env.adminPassword);
    await page.click('button.action-login, button[type="submit"]');

    await completeTwoStepIfChallenged(page, env.adminTotpSecret);

    // Explicit timeouts, because THIS step failing is uniquely expensive: every other spec depends
    // on it, so a slow login does not fail one test, it stops the suite. On 2026-08-12 it sat here
    // for 17.5 minutes and then failed, and 20 tests never ran — the install was simply loaded (two
    // other sessions building assets against it), but nothing said so and the run looked hung.
    await page.waitForURL('**/admin/**', { timeout: 30_000 });

    // And prove we actually got in. Landing back on the login form with an error message also
    // satisfies the URL pattern on some Magento versions, which would save a useless session and
    // fail every later spec somewhere far away from the cause.
    await expect(
        page.locator('#username'),
        'still on the login form — check credentials, or whether the account is locked'
    ).toHaveCount(0, { timeout: 15_000 });

    await page.context().storageState({ path: adminFile });

    await recordSecretKeyAddressing(page);
});

/**
 * Record what this session needs to address the admin by URL, and prove it before anything relies
 * on it.
 *
 * On a stock install `admin/security/use_form_key` is 1 and every admin URL carries a per-route
 * secret key; a constructed URL without one is redirected to the Dashboard, so the suite's 88
 * `adminUrl()` call sites would each measure the Dashboard (#242). The key is an HMAC keyed with
 * the install's crypt key, so it is derived in PHP, here, once, and cross-checked against a key
 * the admin itself rendered in this same session.
 *
 * The cross-check is the point. A wrong key produces no error anywhere: it produces the Dashboard,
 * 200, fully rendered. So the run stops here rather than reporting on the wrong screen for an hour.
 *
 * @param {Page} page a signed-in admin page
 * @returns {Promise<void>}
 */
async function recordSecretKeyAddressing(page: Page): Promise<void> {
    // From the page, never from a cookie: there are two `form_key` cookies on the host, the
    // storefront's and the admin's, and `document.cookie` gives no way to tell them apart.
    const formKey = await page.locator('input[name="form_key"]').first().inputValue().catch(() => '');

    // A link the admin rendered for THIS session, which carries the real key for its own route.
    const rendered = await page.locator('a[href*="/key/"]').first().getAttribute('href').catch(() => null);
    const sample = rendered ? splitKeyedAdminUrl(rendered, env.adminUrl) : null;

    if (!sample) {
        // No keyed link anywhere means the install is not signing admin URLs, which is a valid
        // configuration and the one this suite used to require. Record it and address plainly.
        writeAdminSession({ formKey, keysOn: false });

        return;
    }

    expect(
        formKey,
        'The admin renders keyed URLs but this page carries no form_key input, so no key can be '
        + 'derived for any route. Every constructed admin URL would land on the Dashboard.',
    ).not.toBe('');

    const { keysOn, keys } = deriveSecretKeys(formKey, [sample.route]);

    expect(
        keys[sample.route],
        `Derived the wrong secret key for "${sample.route}". The admin rendered `
        + `${sample.key.slice(0, 12)}… and this run derived ${(keys[sample.route] ?? '').slice(0, 12)}…. `
        + 'Nothing would error if the suite continued: every constructed admin URL would quietly '
        + 'land on the Dashboard instead of the screen under test.',
    ).toBe(sample.key);

    expect(
        keysOn,
        'This session is rendering keyed admin URLs while admin/security/use_form_key reads 0. '
        + 'One of the two is stale, and the suite would address the admin on the wrong assumption.',
    ).toBe(true);

    writeAdminSession({ formKey, keysOn: true });
}
