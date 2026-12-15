import type { Page } from '@playwright/test';
import { createHmac } from 'crypto';

/**
 * RFC 6238, six digits, thirty seconds, SHA-1. The same parameters the server pins.
 *
 * Extracted from `specs/totp-admin.spec.ts` on 2026-09-12 so the admin auth setup can use it too.
 * The setup needs it because this install enforces two-step verification: a freshly seeded admin
 * lands on "Secure this account" rather than the dashboard, and every spec in the suite depends on
 * that login. Pre-seeding a Google Authenticator secret with
 * `bin/magento security:tfa:google:set-secret` and answering the challenge keeps two-step ON, where
 * disabling the module for automation would turn a security control off across the whole install.
 */
export function totp(base32Secret: string, atSeconds = Math.floor(Date.now() / 1000)): string {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const clean = base32Secret.replace(/[^A-Za-z2-7]/g, '').toUpperCase();

    let bits = '';
    for (const char of clean) {
        bits += alphabet.indexOf(char).toString(2).padStart(5, '0');
    }
    const bytes = Buffer.from((bits.match(/.{8}/g) ?? []).map((byte) => parseInt(byte, 2)));

    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(atSeconds / 30)));

    const digest = createHmac('sha1', bytes).update(counter).digest();
    const offset = digest[digest.length - 1] & 0x0f;
    const binary =
        ((digest[offset] & 0x7f) << 24) |
        ((digest[offset + 1] & 0xff) << 16) |
        ((digest[offset + 2] & 0xff) << 8) |
        (digest[offset + 3] & 0xff);

    return (binary % 1_000_000).toString().padStart(6, '0');
}

/**
 * Answers a Google Authenticator challenge when one appears.
 *
 * Shared by the admin auth setup and the role specs: both sign in as a user this install
 * challenges, and a second implementation of the same screen is how the two drift apart.
 *
 * Silent no-op when the secret is empty or no challenge appears, so an install without two-step
 * behaves as it did before.
 *
 * @param {Page} page
 * @param {string} secret Base32 shared secret already activated for the user signing in.
 * @returns {Promise<void>}
 */
export async function completeTwoStepIfChallenged(page: Page, secret: string): Promise<void> {
    if (secret === '') {
        return;
    }

    // Matched by what the field IS rather than by one id, because the screen is Nebula's restyled
    // two-factor page: on this install the field is #tfa-code, which is not a stock id. The
    // placeholder is what has survived the restyle, so it leads the list.
    const otpField = page
        .locator('input[placeholder="000000"], #tfa-otp, input[name="tfa_code"], input[name="otp"]')
        .first();

    // waitFor, not isVisible. `isVisible()` samples the DOM as it is at that instant and its
    // `timeout` option does not make it retry, so this guard ran on the login page the click had
    // not navigated away from yet: the field was absent, the challenge was read as "this install
    // does not have one", and the function no-opped on the one screen it exists to answer (#240).
    const challenged = await otpField
        .waitFor({ state: 'visible', timeout: 20_000 })
        .then(() => true)
        .catch(() => false);

    if (!challenged) {
        return;
    }

    // Submit a YOUNG code. A TOTP is valid for the rest of its thirty-second window, so a code
    // generated at t=27s reaches the server after the window has turned and is refused. Ten demo
    // users sign in back to back, so on any run some of them land near a boundary.
    const secondsIntoWindow = (Date.now() / 1000) % 30;

    if (secondsIntoWindow > 20) {
        await page.waitForTimeout((30 - secondsIntoWindow + 1) * 1000);
    }

    await otpField.fill(totp(secret));
    await page.getByRole('button', { name: /verify|sign in|submit/i }).first().click();

    // THIS SCREEN DOES NOT NAVIGATE ON SUBMIT. The form is `@submit.prevent="verify()"`: Alpine
    // posts the code and moves the browser itself when the server accepts it. So there is no load
    // event to wait for, and waiting for one returns instantly on the page that is already loaded —
    // after which the caller's next `page.goto` races the redirect and Chrome reports the loser as
    // net::ERR_ABORTED on a URL curl serves 200.
    //
    // Nor is "the code field is still on screen" a refusal: it is still there for the whole round
    // trip. The two real outcomes are the URL leaving the two-factor path, and the form's own error
    // element filling in. Waiting for either, and reporting which, is the difference between a
    // diagnosis and a guess — this helper previously claimed a secret mismatch when the secret was
    // identical on both sides, checked.
    const error = page.locator('[x-show="error"], [x-text="error"]').first();

    const outcome = await Promise.race([
        page.waitForURL((url) => !/\/tfa\//.test(url.toString()), { timeout: 20_000 })
            .then(() => 'signed-in' as const),
        error.waitFor({ state: 'visible', timeout: 20_000 }).then(() => 'refused' as const),
    ]).catch(() => 'timed-out' as const);

    if (outcome === 'signed-in') {
        return;
    }

    const said = await error.innerText().catch(() => '');

    throw new Error(
        outcome === 'refused'
            ? `The two-step screen refused the code: "${said.trim()}". The suite's secret and the `
              + 'install\'s must match — re-run fixtures/seed-roles.php with the same '
              + 'NEBULA_DEMO_TOTP_SECRET that is exported for the test command.'
            : 'The two-step screen neither signed in nor reported an error within 20s, so the '
              + `sign-in outcome is unknown. Last URL: ${page.url()}`,
    );
}
