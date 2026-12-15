/**
 * Admin URL secret keys, so the suite can address the admin by URL on an install configured the
 * way real ones are.
 *
 * `admin/security/use_form_key` is 1 on a stock Magento. Every admin URL then carries a per-route
 * secret key, and a constructed deep link without one is redirected to the Dashboard — silently,
 * with a 200 and a real page, which is why a suite that addresses by URL passes while measuring
 * the wrong screen. The README's previous answer was to ask whoever ran the suite to turn the
 * setting off, which nobody can do on a customer's install.
 *
 * The browser cannot derive the key (it is an HMAC keyed with the install's crypt key), but the
 * machine running the suite can, and the suite already depends on being that machine: the route
 * sweep reads `etc/adminhtml/menu.xml` out of the same tree. So the derivation happens in PHP, in
 * `fixtures/admin-secret-key.php`, and only the derived per-route keys cross the boundary.
 *
 * TWO THINGS THIS DELIBERATELY DOES NOT DO.
 *
 * It does not guess whether keys are on: `admin-auth.setup.ts` records what the signed-in session
 * actually rendered, and a disagreement between that and the stored config is an error rather than
 * a preference, because it means one of the two is stale.
 *
 * It does not silently produce an unverified key. The setup proves one computed key against a key
 * harvested from a link the admin rendered, in the same session, before anything relies on it. A
 * wrong key does not fail loudly on its own — it lands on the Dashboard, which is the exact
 * failure this file exists to remove.
 */

import { execFileSync } from 'child_process';
import * as fs from 'fs';
import * as path from 'path';

/** Where the setup records the session's form key for the rest of the run. Gitignored (`auth/*.json`). */
const SESSION_FILE = path.resolve(__dirname, '../auth/admin-form-key.json');

const FIXTURE = path.resolve(__dirname, '../fixtures/admin-secret-key.php');

export type AdminSession = {
    /** The form key of the signed-in session, read from the page rather than from a cookie. */
    formKey: string;
    /** Whether that session's rendered links carry secret keys. */
    keysOn: boolean;
};

/** Per-process cache: the same route is addressed many times in a run. */
const computed = new Map<string, string>();

/**
 * The session recorded by `admin-auth.setup.ts`, or null before it has run.
 *
 * @returns {AdminSession | null}
 */
export function readAdminSession(): AdminSession | null {
    try {
        const parsed = JSON.parse(fs.readFileSync(SESSION_FILE, 'utf8')) as AdminSession;

        return typeof parsed?.formKey === 'string' && parsed.formKey !== '' ? parsed : null;
    } catch {
        return null;
    }
}

/**
 * @param {AdminSession} session
 * @returns {void}
 */
export function writeAdminSession(session: AdminSession): void {
    fs.mkdirSync(path.dirname(SESSION_FILE), { recursive: true });
    fs.writeFileSync(SESSION_FILE, JSON.stringify(session, null, 2));
    computed.clear();
}

/**
 * Derive the secret keys for routes, through Magento's own encryptor.
 *
 * Synchronous on purpose. `adminUrl()` is called in 88 places as a plain string function, and an
 * async variant would mean touching every one of them for a change that is meant to be invisible
 * to specs.
 *
 * @param {string} formKey
 * @param {string[]} routes
 * @returns {{ keysOn: boolean, keys: Record<string, string> }}
 */
export function deriveSecretKeys(formKey: string, routes: string[]): { keysOn: boolean; keys: Record<string, string> } {
    const out = execFileSync('php', [FIXTURE], {
        input: JSON.stringify({ formKey, routes }),
        encoding: 'utf8',
    });

    return JSON.parse(out) as { keysOn: boolean; keys: Record<string, string> };
}

/**
 * The secret key for one route, cached.
 *
 * @param {string} formKey
 * @param {string} route e.g. `cms/page` or `admin/system_config/edit/section/system`
 * @returns {string}
 */
export function secretKeyFor(formKey: string, route: string): string {
    const cacheKey = `${formKey}::${route}`;
    const cached = computed.get(cacheKey);

    if (cached !== undefined) {
        return cached;
    }

    const { keys } = deriveSecretKeys(formKey, [route]);
    const key = keys[route] ?? '';
    computed.set(cacheKey, key);

    return key;
}

/**
 * The route and controller/action a rendered admin URL addresses, plus the key it carries.
 *
 * Used by the setup's cross-check: it takes a link the admin itself rendered and splits it into
 * the route the key was computed for and the key, so the two can be compared without either side
 * being reconstructed from assumptions about URL shape.
 *
 * @param {string} href an absolute admin URL
 * @param {string} adminBase the admin base URL, e.g. https://host/admin
 * @returns {{ route: string, key: string } | null}
 */
export function splitKeyedAdminUrl(href: string, adminBase: string): { route: string; key: string } | null {
    if (!href.startsWith(adminBase)) {
        return null;
    }

    const segments = href.slice(adminBase.length).split('/').filter((s) => s !== '');
    const keyAt = segments.indexOf('key');

    if (keyAt < 1 || !segments[keyAt + 1]) {
        return null;
    }

    // Only the first three segments are hashed; the rest are ordinary route parameters.
    return { route: segments.slice(0, Math.min(3, keyAt)).join('/'), key: segments[keyAt + 1] };
}
