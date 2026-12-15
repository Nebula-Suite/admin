import { test, expect, Page } from '@playwright/test';
import { createHmac } from 'crypto';
import { adminUrl, env } from '../support/env';

/**
 * Two-step verification on the ADMIN, end to end: enrol, be gated, get through, clean up.
 *
 * WHY THIS FILE EXISTS RATHER THAN MORE UNIT TESTS
 *
 * The gate is a predispatch observer with an allowlist. Every part of it is unit-testable except
 * the only thing that matters: whether an administrator who turns the factor on can still get back
 * in. An allowlist missing the challenge route produces a redirect loop; one missing logout
 * produces a session with no exit. Both look correct in the source, both pass every unit test, and
 * both lock somebody out of an admin that only the shell can rescue.
 *
 * WHY IT USES THE CEREMONY ADMIN
 *
 * Magento's `admin/security/admin_account_sharing = 0` terminates a user's other sessions when they
 * sign in again. Enrolling and gating the shared `qoliber` admin would invalidate the stored
 * super-admin session every other admin spec reuses, which is the defect the handoff records: nine
 * specs went red and it read as nine broken routes rather than one broken session.
 */

/**
 * IF THIS FILE FAILS PART WAY THROUGH, THE CEREMONY ADMIN MAY BE LEFT ENROLLED AND GATED.
 *
 * The cleanup below cannot always rescue it: once the gate holds a session, reaching the page with
 * the "Turn off" button requires a code, and a test that failed before capturing one has none. That
 * is not a flaw in the cleanup, it is the product working, and it is exactly why the reset command
 * exists. Recover with:
 *
 *     bin/magento nebula:passkey:reset-two-step --user=qoliber_ceremony
 *
 * Measured, not assumed: a deliberately broken allowlist left this account gated during a mutation
 * run, and the command above is what got it back.
 */
test.use({ storageState: { cookies: [], origins: [] } });

/**
 * Serial, for the reason the customer file records: every test enrols, exercises and then disables
 * the SAME account, because a second factor is a property of an account rather than of a session.
 * In parallel they interleave and one test's enrolment is another's "already on".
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
 * A code from the NEXT window.
 *
 * Forced by the product rather than chosen. Confirming an enrolment spends the step of the code
 * that proved it, and the server's drift tolerance is one step either way, so for the rest of that
 * window there is no unspent code it will accept. The alternative is sleeping thirty seconds in
 * every test that signs in after enrolling.
 */
function nextWindowCode(secret: string): string {
    return totp(secret, Math.floor(Date.now() / 1000) + 30);
}

const TWO_STEP = 'nebulapasskey/totp/index';

async function signIn(page: Page): Promise<void> {
    await page.goto(adminUrl(''), { waitUntil: 'domcontentloaded' });
    if (await page.locator('#username').count()) {
        await page.fill('#username', env.ceremonyAdminUser);
        await page.fill('#login', env.ceremonyAdminPassword);
        await page.locator('button.action-login, button[type="submit"]').first().click();
        await page.waitForLoadState('domcontentloaded');
    }
}

/** Enrol, and return the secret plus the recovery codes shown once on confirmation. */
async function enrol(page: Page): Promise<{ secret: string; recoveryCodes: string[] }> {
    await page.goto(adminUrl(TWO_STEP), { waitUntil: 'domcontentloaded' });
    await page.locator('button:has-text("Set up two-step verification")').click();
    await page.waitForLoadState('domcontentloaded');

    const secret = ((await page.locator('.nebula-two-step__secret').textContent()) ?? '').replace(/\s/g, '');
    expect(secret, 'the enrolment page did not offer a typable secret').not.toBe('');

    await page.fill('#nebula-two-step-code', totp(secret));
    await page.locator('button:has-text("Turn on two-step verification")').click();
    await page.waitForLoadState('domcontentloaded');

    const recoveryCodes = await page.locator('.nebula-two-step__code').allTextContents();

    return { secret, recoveryCodes: recoveryCodes.map((c) => c.trim()) };
}

/**
 * Leave the account with no second factor, whichever state it is in.
 *
 * Cleanup matters more here than in the customer file: the ceremony admin is shared with
 * `passkey-ceremony.spec.ts`, so a factor left on would gate a spec that knows nothing about it.
 * If a code is needed to get past the gate first, one is given.
 */
async function disable(page: Page, code?: string): Promise<void> {
    await page.goto(adminUrl(TWO_STEP), { waitUntil: 'domcontentloaded' });

    if (page.url().includes('totp/challenge') && code !== undefined) {
        await page.fill('#nebula-two-step-challenge-code', code);
        await page.locator('button:has-text("Verify")').click();
        await page.waitForLoadState('domcontentloaded');
        await page.goto(adminUrl(TWO_STEP), { waitUntil: 'domcontentloaded' });
    }

    const off = page.locator('button:has-text("Turn off two-step verification")');
    const cancel = page.locator('button:has-text("Cancel this setup")');

    if (await off.count()) {
        await off.first().click();
    } else if (await cancel.count()) {
        await cancel.first().click();
    }
    await page.waitForLoadState('domcontentloaded');
}

test.describe('Admin two-step verification', () => {
    /**
     * The control, and it runs first on purpose. If an administrator with no factor were gated,
     * every assertion below would pass for the wrong reason.
     */
    test('an administrator with no second factor is not gated', async ({ page }) => {
        await signIn(page);
        await page.goto(adminUrl('admin/dashboard'), { waitUntil: 'domcontentloaded' });

        expect(page.url(), 'an administrator with no factor was sent to the challenge').not.toContain(
            'totp/challenge',
        );
    });

    /**
     * Enrolment is only real once a code from the secret has been produced. The recovery codes
     * appearing is the observable proof the server agreed: they are issued at the moment the factor
     * becomes real and never before.
     */
    test('enrolling shows a secret and, once proved, ten recovery codes', async ({ page }) => {
        await signIn(page);
        const { recoveryCodes } = await enrol(page);

        await expect(page.locator('.nebula-two-step__codes')).toHaveCount(1);
        expect(recoveryCodes).toHaveLength(10);
        await expect(page.locator('.nebula-two-step__status')).toContainText('Two-step verification is on');

        // Shown once: a reload must not reprint them into the browser's history.
        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect(page.locator('.nebula-two-step__codes')).toHaveCount(0);

        await disable(page, recoveryCodes[0]);
    });

    /**
     * THE ASSERTION THIS FILE EXISTS FOR, in both directions.
     *
     * A fresh sign-in with the factor on is held at the challenge, for the WHOLE admin rather than
     * for some of it, and a correct code gets through. A gate that holds but cannot be passed is
     * the same outcome as a lockout, so the two halves belong in one test: neither is good news
     * without the other.
     *
     * The orders grid is asked for by name because gating only the dashboard is the failure that
     * would look like success.
     */
    test('a fresh session is gated everywhere, and a correct code gets through', async ({ page }) => {
        await signIn(page);
        const { secret, recoveryCodes } = await enrol(page);

        // A new session: the enrolling one is already verified, since it just proved the factor.
        await page.context().clearCookies();
        await signIn(page);

        await page.goto(adminUrl('admin/dashboard'), { waitUntil: 'domcontentloaded' });
        expect(page.url(), 'the gate let an unverified session reach the dashboard').toContain(
            'totp/challenge',
        );

        await page.goto(adminUrl('sales/order'), { waitUntil: 'domcontentloaded' });
        expect(page.url(), 'the gate covered the dashboard but not the orders grid').toContain(
            'totp/challenge',
        );

        await page.fill('#nebula-two-step-challenge-code', nextWindowCode(secret));
        await page.locator('button:has-text("Verify")').click();
        await page.waitForLoadState('domcontentloaded');

        expect(page.url(), 'a correct code did not get the administrator past the gate').not.toContain(
            'totp/challenge',
        );

        await disable(page, recoveryCodes[0]);
    });

    /**
     * A recovery code is the other way in, and it is the one that matters when a phone is gone.
     * Single use, so spending it here is the assertion rather than a side effect.
     */
    test('a recovery code gets the administrator in', async ({ page }) => {
        await signIn(page);
        const { recoveryCodes } = await enrol(page);

        await page.context().clearCookies();
        await signIn(page);

        await page.goto(adminUrl('admin/dashboard'), { waitUntil: 'domcontentloaded' });
        expect(page.url()).toContain('totp/challenge');

        await page.fill('#nebula-two-step-challenge-code', recoveryCodes[0]);
        await page.locator('button:has-text("Verify")').click();
        await page.waitForLoadState('domcontentloaded');

        expect(page.url(), 'a recovery code did not get the administrator in').not.toContain(
            'totp/challenge',
        );

        await disable(page, recoveryCodes[1]);
    });

    /**
     * Whatever happened above, this account must not be left with a second factor: the ceremony
     * admin is shared with `passkey-ceremony.spec.ts`, which knows nothing about this one.
     */
    test.afterAll(async ({ browser }) => {
        const page = await browser.newPage({ storageState: { cookies: [], origins: [] } });
        await signIn(page);
        await disable(page);
        await page.close();
    });
});
