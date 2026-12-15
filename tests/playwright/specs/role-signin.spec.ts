/**
 * Can a role built from each shipped template sign in at all? (#287)
 *
 * `role-templates.spec.ts` asks whether a template enforces the boundary it advertises. This file
 * asks the question underneath it: whether the role can reach anything. On an install that
 * enforces two-step verification the screens that answer the challenge are themselves ACL-guarded,
 * so a template that does not grant those resources produces a user who signs in, is refused the
 * screen that would let them finish, and lands on no route at all. Eight of the ten templates were
 * in that state; the suite never saw it because its own fixture added the missing resource before
 * seeding.
 *
 * WHAT THIS ASSERTS, AND WHY NOT THE OBVIOUS THING.
 *
 * Not body text. Magento renders the whole admin shell around a 404 and around the access-denied
 * page, so "the page contains the dashboard heading" is true in cases this has to fail on. What is
 * left is the URL the browser ended on, the status of the navigation, and whether the session is
 * still signed in — a refused role is bounced back to the login form, and that is observable
 * without reading a word of the page.
 *
 * Requires:  NEBULA_DEMO_PASSWORD='…' NEBULA_DEMO_TOTP_SECRET='…' php fixtures/seed-roles.php
 * Cleans up: php tests/playwright/fixtures/teardown-roles.php
 */

import { test, expect } from '@playwright/test';
import { demo, demoPassword, attemptSignIn } from '../support/roles';
import { env } from '../support/env';

// `default`, not `serial`: one worker and one session at a time, because ten parallel logins trip
// Magento's own login throttling and `admin/security/admin_account_sharing` terminates a user's
// other sessions when they sign in again — but a failing template must not take the rest of the
// run with it. Under `serial` the first red reported "1 failed, 7 did not run", which is the one
// number this file exists to produce (eight of ten) turned into no number at all.
test.describe.configure({ mode: 'default' });

test.skip(
    !demoPassword,
    'NEBULA_DEMO_PASSWORD is unset, so this install has no seeded demo roles. '
    + 'Run: export NEBULA_DEMO_PASSWORD=… && php tests/playwright/fixtures/seed-roles.php, '
    + 'then npx playwright test --project=roles.',
);

test.describe('every shipped role template can sign in', () => {
    for (const who of Object.values(demo)) {
        test(`${who.template} reaches a route after two-step`, async ({ page }) => {
            await attemptSignIn(page, who);

            await expect(
                page.locator('#username'),
                `${who.template} could not get past sign-in: the browser is back on the login form `
                + `at ${page.url()}. On an install that enforces two-step this is what a template `
                + 'missing Magento_TwoFactorAuth::tfa looks like — the role is refused the screen '
                + 'that answers the challenge, so it reaches no route at all (#287).',
            ).toBeHidden({ timeout: 15_000 });

            expect(
                page.url(),
                `${who.template} never left the two-step path: ${page.url()}. `
                + '`tfa/tfa/accessdenied` is Magento refusing the screens that answer the challenge, '
                + 'which need Magento_TwoFactorAuth::tfa; stalling on the enrolment screen instead '
                + 'means Magento_TwoFactorAuth::config. Either way the role reaches no route (#287).',
            ).not.toMatch(/\/tfa\//);

            // The dashboard, because it is the one route every template grants — an Analyst
            // "looks and does not touch" and this is what it may look at. Any narrower route
            // would be testing that template's own boundary instead of its ability to sign in.
            const response = await page.goto(`${env.adminUrl}/admin/dashboard/`);

            expect(
                response?.status() ?? 0,
                `${who.template} got ${response?.status()} on the dashboard.`,
            ).toBeLessThan(400);

            expect(
                page.url(),
                `${who.template} asked for the dashboard and landed on ${page.url()}.`,
            ).toMatch(/dashboard/);

            await expect(
                page.locator('#username'),
                `${who.template} was signed out again by the time it reached the dashboard, so the `
                + 'session never held. A 200 on the login form is not access.',
            ).toBeHidden();
        });
    }
});
