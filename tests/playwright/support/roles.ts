/**
 * Helpers for the role-template boundary specs.
 *
 * These specs are the reason the templates exist. Every template makes a claim
 * in its own description — "cannot issue credit memos", "cannot change how the
 * shop is configured" — and until something tries the route and is refused,
 * those claims are documentation. The registry proves the resource SET is right;
 * only a browser proves Magento then enforces it.
 *
 * WHY THIS FILE IS SO CAREFUL ABOUT PASSING.
 *
 * The first version of it passed four tests and proved nothing. Magento's admin
 * signs every URL with a per-session secret key, so a CONSTRUCTED admin URL
 * silently redirects to the Dashboard — for every route and every user, allowed
 * or not. A denial check that accepts "ended up on the Dashboard" therefore
 * passes for the wrong reason, always. Worse, the positive control passed too:
 * it looked for /Configuration/ in the page body and the Dashboard's Quick Links
 * contain the word "Configuration".
 *
 * So every helper here asserts the URL it actually landed on, not just what the
 * page says, and the suite refuses to run at all unless route access is
 * observable. A test that cannot fail is not a test.
 */

import { expect, Page } from '@playwright/test';
import { env } from './env';
import { completeTwoStepIfChallenged } from './totp';

/** The password seed-roles.php was run with. Never defaulted — see below. */
export const demoPassword = process.env.NEBULA_DEMO_PASSWORD || '';

export interface DemoUser {
    /** Username created by seed-roles.php. */
    user: string;
    /** The template the role was built from. */
    template: string;
}

export const demo = {
    developer: { user: 'demo.developer', template: 'developer' },
    owner: { user: 'demo.owner', template: 'store_owner' },
    manager: { user: 'demo.manager', template: 'store_manager' },
    merchandiser: { user: 'demo.merchandiser', template: 'merchandiser' },
    content: { user: 'demo.content', template: 'content_marketing' },
    sales: { user: 'demo.sales', template: 'sales_agent' },
    supervisor: { user: 'demo.supervisor', template: 'sales_supervisor' },
    service: { user: 'demo.service', template: 'customer_service' },
    finance: { user: 'demo.finance', template: 'finance' },
    analyst: { user: 'demo.analyst', template: 'analyst' },
} as const satisfies Record<string, DemoUser>;

// The setting below is named for form keys and controls secret keys. See the note in
// `run-roles-gate.sh`; there is no `admin/security/use_secret_key` path in Magento.
const SECRET_KEY_HELP = `
Magento's admin secret key is ON, so a constructed admin URL redirects to the
Dashboard regardless of permissions and no route-level assertion can mean
anything. Turn it off for this install:

  bin/magento config:set admin/security/use_form_key 0
  bin/magento cache:clean config

Restore it afterwards with:

  bin/magento config:set admin/security/use_form_key 1

This suite deliberately refuses to run rather than report green against an
environment where every check would pass for the wrong reason.
`;

/** True when the browser ended up on the admin dashboard. */
function onDashboard(page: Page): boolean {
    return /\/dashboard\/?(\?|$)/.test(page.url());
}

/**
 * Drive the sign-in and stop, asserting nothing about where it ended up.
 *
 * Split out of `signInAs` for the #287 spec, which is about sign-in itself: a role refused the
 * two-step screens is sent back to the login form, and `signInAs` reports that as "could not sign
 * in — has the seed been run with this password", which is a true sentence about the wrong cause.
 * A caller that is testing the outcome needs to make its own assertion about it.
 *
 * These specs cannot reuse `auth/admin.json` like the rest of the suite: the
 * whole point is to be somebody else, with less.
 */
export async function attemptSignIn(page: Page, who: DemoUser): Promise<void> {
    expect(
        demoPassword.length,
        'NEBULA_DEMO_PASSWORD is unset. Run seed-roles.php with it first; these '
        + 'specs deliberately have no fallback credential.',
    ).toBeGreaterThan(0);

    await page.goto(env.adminUrl);
    await page.fill('#username', who.user);
    await page.fill('#login', demoPassword);
    await page.click('button.action-login, button[type="submit"]');

    // On an install that enforces two-step the credentials alone land on the challenge, and a
    // demo user who never answers it reaches no route at all — which reads as a broken seed
    // rather than an unanswered screen.
    await completeTwoStepIfChallenged(page, env.demoTotpSecret);
}

export async function signInAs(page: Page, who: DemoUser): Promise<void> {
    await attemptSignIn(page, who);

    await expect(
        page.locator('#username'),
        `Could not sign in as ${who.user}. Has seed-roles.php been run with this password?`,
    ).toBeHidden({ timeout: 15_000 });
}

/**
 * Fails the run unless route access is actually observable.
 *
 * Called once, as the first test, signed in as the Developer demo user — the one
 * role that holds the root resource. If *it* cannot land on a route, nothing is
 * being measured and every later assertion is noise.
 */
export async function assertRoutesAreObservable(page: Page): Promise<void> {
    await page.goto(`${env.adminUrl}/catalog/product/`);

    expect(onDashboard(page), SECRET_KEY_HELP).toBe(false);
    expect(
        /catalog\/product/.test(page.url()),
        `Developer could not reach catalog/product/ — landed on ${page.url()}.${SECRET_KEY_HELP}`,
    ).toBe(true);
}

/**
 * Assert a route is refused for the signed-in role.
 *
 * Refusal is positive evidence only: an explicit denial page, a 403/404, or a
 * bounce to the Dashboard *given* that the environment check above proved a
 * permitted role does NOT bounce. Body text is never enough on its own — the
 * Dashboard mentions half the admin in its Quick Links.
 */
export async function expectDenied(page: Page, route: string): Promise<void> {
    const response = await page.goto(`${env.adminUrl}/${route.replace(/^\//, '')}`);
    const status = response?.status() ?? 0;

    // A crash is not a denial. Without this, any 500 on a route a role cannot
    // reach would read as "refused" and the assertion would pass for the worst
    // possible reason — the strictest thing this file can do is refuse to
    // interpret a server error as a security outcome.
    expect(
        status < 500,
        `Route "${route}" returned ${status}. The role may well lack permission, but a `
        + '500 is a crash, not a refusal, and this assertion will not treat it as one.',
    ).toBe(true);

    if (status === 403 || status === 404) {
        return;
    }

    const body = await page.locator('body').innerText();
    const deniedPage = /you need more permissions|need permissions to view|not allowed to access/i.test(body);

    expect(
        deniedPage || onDashboard(page),
        `Route "${route}" was NOT refused: it returned ${status} and stayed on ${page.url()}. `
        + 'The page rendered for a role that should not reach it.',
    ).toBe(true);
}

/**
 * Assert a route IS reachable, so a spec cannot pass by denying everything.
 *
 * Checks the landed URL rather than the page body, because matching a heading in
 * the body is exactly how the first version of this file "passed" while sitting
 * on the Dashboard.
 */
export async function expectAllowed(page: Page, route: string): Promise<void> {
    const cleaned = route.replace(/^\//, '').replace(/\/$/, '');
    await page.goto(`${env.adminUrl}/${cleaned}/`);

    // The Dashboard is a bounce destination AND a legitimate route — it is the
    // only thing an Analyst can reach. Only call it a bounce when it is not
    // what was asked for.
    if (!/dashboard/.test(cleaned)) {
        expect(
            onDashboard(page),
            `Route "${route}" bounced to the Dashboard for a role that should reach it.`,
        ).toBe(false);
    }

    expect(
        page.url().includes(cleaned.split('/')[0]),
        `Route "${route}" did not render for a role that should reach it — landed on ${page.url()}.`,
    ).toBe(true);
}
