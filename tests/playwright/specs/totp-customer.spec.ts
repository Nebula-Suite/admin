import { test, expect, Page } from '@playwright/test';
import { createHmac } from 'crypto';
import { env } from '../support/env';

/**
 * Customer two-step verification, end to end, including the gate.
 *
 * Magento ships no customer two-factor authentication, so unlike the admin half of this module
 * there is nothing to integrate with and everything here is new code: the enrolment, the challenge,
 * the recovery codes, and the predispatch gate that stands between a half-authenticated session and
 * the rest of the storefront.
 *
 * The codes are computed in the test rather than read off a screen, which is what makes this an
 * end-to-end test rather than a click-through: the secret is scraped from the enrolment page and a
 * real RFC 6238 code is derived from it here. If the server and this file ever disagree about the
 * period, the digits or the algorithm, every test below fails.
 *
 * THE ASSERTION THAT MATTERS MOST is not that a correct code works. It is that a session which has
 * not answered the challenge cannot reach anything: not the account pages, not the cart, not
 * checkout. Between signing in and passing the second factor the session already holds the
 * customer's addresses and saved payment methods, so a gate that only covered `customer/*` would
 * leave most of what an attacker wanted reachable.
 */

const STORE = env.baseUrl;
const EMAIL = 'totp_pw@qa.seed.test';
const PASSWORD = 'Playwright123!';

test.use({ storageState: { cookies: [], origins: [] } });

/**
 * Serial, and that is not a workaround.
 *
 * Every test here enrols, exercises and then disables the SAME customer account, because a second
 * factor is a property of an account rather than of a session. Run in parallel they interleave: one
 * test's enrolment is another's "already on", and the failures read as product bugs. The first run
 * of this file failed six of seven that way.
 */
test.describe.configure({ mode: 'serial' });

/** RFC 6238, six digits, thirty seconds, SHA-1. The same parameters the server pins. */
function totp(base32Secret: string, atSeconds = Math.floor(Date.now() / 1000)): string {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const clean = base32Secret.replace(/[^A-Za-z2-7]/g, '').toUpperCase();

    let bits = '';
    for (const char of clean) {
        bits += alphabet.indexOf(char).toString(2).padStart(5, '0');
    }
    const bytes = Buffer.from(
        (bits.match(/.{8}/g) ?? []).map((byte) => parseInt(byte, 2)),
    );

    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(atSeconds / 30)));

    const digest = createHmac('sha1', bytes).update(counter).digest();
    const offset = digest[digest.length - 1] & 0x0f;
    const binary =
        ((digest[offset] & 0x7f) << 24) |
        (digest[offset + 1] << 16) |
        (digest[offset + 2] << 8) |
        digest[offset + 3];

    return (binary % 1_000_000).toString().padStart(6, '0');
}

/**
 * Sign in from a clean slate.
 *
 * The cookies are cleared first because this file runs serially and therefore shares one browser
 * context across its tests. Navigating to the login page while already signed in redirects to the
 * account page, and the failure then reads as "the login form has no email field", which is a
 * confusing way to discover you were already logged in.
 */
/**
 * A code from the NEXT time step.
 *
 * Confirming an enrolment spends the step whose code confirmed it, so for the rest of that
 * thirty-second window there is no usable current code. Every test here enrols and then immediately
 * signs in, which lands inside that window every time. The next step's code is inside the server's
 * one-step drift tolerance and has not been spent, so it is what a real customer's app would show
 * them a moment later.
 */
function nextCode(secret: string): string {
    return totp(secret, Math.floor(Date.now() / 1000) + 30);
}

async function signIn(page: Page): Promise<void> {
    await page.context().clearCookies();
    await page.goto(`${STORE}/customer/account/login/`, { waitUntil: 'domcontentloaded' });
    await page.fill('[name="login[username]"]', EMAIL);
    await page.fill('[name="login[password]"]', PASSWORD);
    // Submitted through the form, not through `#send2` — that is Luma's id for the login submit
    // and exists on no other theme, so this clicked nothing on an NFT storefront.
    await page
        .locator('form#login-form')
        .locator('button[type="submit"], input[type="submit"]')
        .first()
        .click();
    await page.waitForLoadState('domcontentloaded');
}

/** Enrol and return the secret plus the recovery codes shown once on confirmation. */
async function enrol(page: Page): Promise<{ secret: string; recoveryCodes: string[] }> {
    await page.goto(`${STORE}/passkey/account_totp/`, { waitUntil: 'domcontentloaded' });
    await page.click('button:has-text("Set up two-step verification")');
    await page.waitForLoadState('domcontentloaded');

    const secret = ((await page.locator('.nebula-passkey-twostep-secret').textContent()) ?? '')
        .replace(/\s/g, '');
    expect(secret, 'the enrolment page did not show a secret').not.toBe('');

    await page.fill('input[name="code"]', totp(secret));
    await page.click('button:has-text("Turn on two-step verification")');
    await page.waitForLoadState('domcontentloaded');

    const recoveryCodes = await page.locator('.nebula-passkey-twostep-code-list code').allTextContents();

    return { secret, recoveryCodes };
}

/**
 * Leave the account with no second factor, so each test starts from the same place.
 *
 * Handles both states it can be left in. A CONFIRMED factor needs a code to remove, which is the
 * product rule under test elsewhere in this file. An enrolment merely STARTED needs none, and
 * clearing it matters just as much: an abandoned enrolment leaves the account page showing "scan
 * this" rather than "set up", and the next test cannot find the button it is looking for.
 */
async function disable(page: Page, recoveryCode?: string): Promise<void> {
    await page.goto(`${STORE}/passkey/account_totp/`, { waitUntil: 'domcontentloaded' });

    const confirmed = page.locator('form:has-text("Turn off two-step verification")');
    if ((await confirmed.count()) > 0 && recoveryCode !== undefined) {
        // A RECOVERY code, not a TOTP one, and that is forced by the product rather than chosen.
        // A test enrols and then signs in within the same thirty-second window, which spends both
        // the current step and the next; the server's drift tolerance is one step either way, so
        // for the rest of that window there is no unspent code it will accept. Waiting thirty
        // seconds in every cleanup is the alternative. Recovery codes are not time-bound, which is
        // exactly why they exist.
        await confirmed.locator('input[name="code"]').fill(recoveryCode);
        await confirmed.locator('button:has-text("Turn off")').click();
        await page.waitForLoadState('domcontentloaded');
        return;
    }

    const pending = page.locator('button:has-text("Cancel")');
    if ((await pending.count()) > 0) {
        await pending.click();
        await page.waitForLoadState('domcontentloaded');
    }
}

/** Every test starts from an account with no second factor, whatever the last one left behind. */
test.beforeEach(async ({ page }) => {
    await signIn(page);
    if (page.url().includes('totp/challenge')) {
        // A previous run left a confirmed factor whose secret this test does not know. Nothing can
        // clear it from the browser, so say so rather than fail six tests with a confusing message.
        throw new Error(
            'The test account has a confirmed second factor left over from an earlier run. '
            + 'Clear customer_totp_secret for totp_pw@qa.seed.test and re-run.',
        );
    }
    await disable(page);
});

test.describe('Customer two-step verification', () => {
    /**
     * The control for everything else. A customer with no second factor signs in and lands on their
     * account exactly as before; if the gate were firing for the wrong people, this is what catches
     * it, and it catches it before any of the other failures become confusing.
     */
    test('a customer without a second factor is not challenged', async ({ page }) => {
        await signIn(page);

        // Asserted as "was not redirected to the challenge", not as "the words do not appear":
        // the account sidebar now carries a Two-step verification link on every page, so a text
        // assertion here fails for a reason that has nothing to do with the gate.
        await expect(page).toHaveURL(/customer\/account/);
        await expect(page).not.toHaveURL(/totp\/challenge/);
    });

    test('enrolling shows a QR code, a typable secret and one set of recovery codes', async ({ page }) => {
        await signIn(page);
        const { secret, recoveryCodes } = await enrol(page);

        expect(secret.length, 'the secret is too short to be a 160-bit key').toBeGreaterThanOrEqual(32);
        expect(recoveryCodes.length, 'no recovery codes were issued').toBe(10);
        await expect(page.locator('body')).toContainText('Two-step verification is on');

        // Shown once and only once: a refresh must not put them back on screen.
        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect(page.locator('.nebula-passkey-twostep-code-list')).toHaveCount(0);

        await disable(page, recoveryCodes.at(-1));
    });

    /**
     * The gate, asserted where it actually matters. Not on the account page, which anyone would
     * think to protect, but on the cart: an unverified session is a signed-in session, and the cart
     * and checkout are what it can otherwise spend.
     */
    test('an unverified session cannot reach the storefront, not even the cart', async ({ page }) => {
        await signIn(page);
        const { secret, recoveryCodes } = await enrol(page);

        // A fresh session: sign in again, and this time the second factor is outstanding.
        await signIn(page);

        await expect(page).toHaveURL(/totp\/challenge/);

        for (const route of ['customer/account', 'checkout/cart', 'customer/account/edit']) {
            await page.goto(`${STORE}/${route}/`, { waitUntil: 'domcontentloaded' });
            await expect(page, `${route} was reachable without the second factor`)
                .toHaveURL(/totp\/challenge/);
        }

        // And the way out is still open, or a customer who lost their phone is stuck for ever.
        await page.goto(`${STORE}/customer/account/logout/`, { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(1500);
        await signIn(page);
        await page.fill('input[name="code"]', nextCode(secret));
        await page.click('button:has-text("Continue")');
        await page.waitForLoadState('domcontentloaded');

        await expect(page).toHaveURL(/customer\/account/);
        await disable(page, recoveryCodes.at(-1));
    });

    test('a wrong code is refused and the session stays gated', async ({ page }) => {
        await signIn(page);
        const { secret, recoveryCodes } = await enrol(page);

        await signIn(page);

        await page.fill('input[name="code"]', '000000');
        await page.click('button:has-text("Continue")');
        await page.waitForLoadState('domcontentloaded');

        await expect(page).toHaveURL(/totp\/challenge/);
        await expect(page.locator('body')).toContainText('was not correct');

        await page.fill('input[name="code"]', nextCode(secret));
        await page.click('button:has-text("Continue")');
        await page.waitForLoadState('domcontentloaded');
        await expect(page).toHaveURL(/customer\/account/);

        await disable(page, recoveryCodes.at(-1));
    });

    /**
     * The replay case, which is the one a click-through would never find: a code stays valid for its
     * whole thirty-second window, so without the spent-step check the same six digits work twice.
     */
    test('the same code cannot be used twice', async ({ page }) => {
        await signIn(page);
        const { secret, recoveryCodes } = await enrol(page);
        const code = nextCode(secret);

        await signIn(page);
        await page.fill('input[name="code"]', code);
        await page.click('button:has-text("Continue")');
        await page.waitForLoadState('domcontentloaded');
        await expect(page).toHaveURL(/customer\/account/);

        // Same code, immediately, in a different session. Still inside its window.
        await signIn(page);
        await page.fill('input[name="code"]', code);
        await page.click('button:has-text("Continue")');
        await page.waitForLoadState('domcontentloaded');

        await expect(page, 'a code already spent signed a second session in').toHaveURL(/totp\/challenge/);

        // Back in with a recovery code rather than another TOTP one. Both the current step and the
        // next are now spent, and the server tolerates one step of drift, so within this window
        // there is no TOTP code it can accept. That is the replay protection being thorough, not a
        // gap: a real customer waits thirty seconds, and a test should not.
        await page.fill('input[name="code"]', recoveryCodes[0]);
        await page.click('button:has-text("Continue")');
        await page.waitForLoadState('domcontentloaded');
        await expect(page).toHaveURL(/customer\/account/);

        await disable(page, recoveryCodes.at(-1));
    });

    /**
     * The way back in when the phone is gone. Without this the feature is a way to lose an account.
     */
    test('a recovery code gets a customer in, once', async ({ page }) => {
        await signIn(page);
        const { secret, recoveryCodes } = await enrol(page);

        await signIn(page);
        await page.fill('input[name="code"]', recoveryCodes[0]);
        await page.click('button:has-text("Continue")');
        await page.waitForLoadState('domcontentloaded');

        await expect(page).toHaveURL(/customer\/account/);
        await expect(page.locator('body')).toContainText('recovery code');

        // Spent. The same one must not work again.
        await signIn(page);
        await page.fill('input[name="code"]', recoveryCodes[0]);
        await page.click('button:has-text("Continue")');
        await page.waitForLoadState('domcontentloaded');
        await expect(page, 'a spent recovery code was accepted again').toHaveURL(/totp\/challenge/);

        await page.fill('input[name="code"]', recoveryCodes[1]);
        await page.click('button:has-text("Continue")');
        await page.waitForLoadState('domcontentloaded');
        await expect(page).toHaveURL(/customer\/account/);

        await disable(page, recoveryCodes.at(-1));
    });

    /**
     * Turning it off needs the factor itself. Otherwise anyone reaching an unlocked browser strips
     * the protection in one click and the whole feature is decorative.
     */
    test('turning it off requires a code', async ({ page }) => {
        await signIn(page);
        const { recoveryCodes } = await enrol(page);

        const form = page.locator('form:has-text("Turn off two-step verification")');
        await form.locator('input[name="code"]').fill('000000');
        await form.locator('button:has-text("Turn off")').click();
        await page.waitForLoadState('domcontentloaded');

        await expect(page.locator('body')).toContainText('was not correct');
        await expect(
            page.locator('form:has-text("Turn off two-step verification")'),
            'a wrong code turned the second factor off',
        ).toHaveCount(1);

        await disable(page, recoveryCodes.at(-1));
        await expect(page.locator('body')).toContainText('Two-step verification is off');
    });
});

/**
 * A passkey and a second factor on the same account.
 *
 * The interaction is the point. A customer who enrols both and is then asked for a TOTP code after
 * a passkey sign-in has been asked to prove two things twice, and that is the experience that makes
 * people turn both off. A user-verified passkey IS two factors, so it answers the challenge.
 *
 * Its own describe block with its own authenticator, and serial with the block above because both
 * drive the same account.
 */
test.describe('A passkey answers the second factor', () => {
    test.describe.configure({ mode: 'serial' });

    test('a user-verified passkey sign-in skips the challenge', async ({ page }) => {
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

        await signIn(page);

        // Enrol a passkey.
        await page.goto(`${STORE}/passkey/account_passkey/`, { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(600);
        await page.evaluate(() => { window.prompt = () => 'Virtual key'; });
        await page.click('[data-passkey-add]');
        await expect(page.locator('[data-passkey-table]')).toBeVisible({ timeout: 20_000 });

        // And a second factor.
        const { recoveryCodes } = await enrol(page);

        // Sign out, then back in with the passkey alone.
        await page.goto(`${STORE}/customer/account/logout/`, { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(1500);
        await page.goto(`${STORE}/customer/account/login/`, { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(1000);
        await page.fill('[name="login[username]"]', EMAIL);
        await page.click('[data-passkey-submit]');
        await page.waitForLoadState('domcontentloaded');
        await page.waitForTimeout(1500);

        await expect(page, 'a user-verified passkey should answer the second factor')
            .not.toHaveURL(/totp\/challenge/);
        await expect(page).toHaveURL(/customer\/account/);

        // Clean up both.
        await disable(page, recoveryCodes.at(-1));
        await page.goto(`${STORE}/passkey/account_passkey/`, { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(600);
        page.once('dialog', (dialog) => dialog.accept());
        await page.click('[data-passkey-rows] .nebula-passkey-account-action >> nth=1');
        await expect(page.locator('[data-passkey-empty]')).toBeVisible({ timeout: 15_000 });
        await client.send('WebAuthn.removeVirtualAuthenticator', { authenticatorId });
    });
});
