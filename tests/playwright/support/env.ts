import { readAdminSession, secretKeyFor } from './admin-secret-key';

/**
 * Centralised access to the Playwright environment configuration, matching the
 * variable names used across e2e suites (BASE_URL / ADMIN_URL / ...).
 */
/**
 * Reads a variable that has no sensible default.
 *
 * A hostname fallback does not make the suite more forgiving, it makes a missing setting look like
 * a broken install: the run targets somewhere else and the report never says where. Nobody can
 * create the host a default names, so the default is always wrong on a machine that needs it.
 */
function required(name: string, hint: string): string {
    const value = process.env[name];

    if (!value) {
        throw new Error(
            `${name} is not set.\n${hint}\n`
            + 'Copy tests/playwright/.env.playwright to .env.playwright.local and set it there; '
            + 'that file is gitignored and wins over the tracked example.',
        );
    }

    return value;
}

const baseUrl = required('BASE_URL', 'The storefront URL of the install under test.').replace(/\/$/, '');

/** The admin front name, which is `admin` on a stock install and anything on a hardened one. */
export const adminPath = (process.env.ADMIN_PATH || 'admin').replace(/^\/|\/$/g, '');

export const env = {
    baseUrl,
    adminUrl: (process.env.ADMIN_URL || `${baseUrl}/${adminPath}`).replace(/\/$/, ''),
    adminUser: process.env.ADMIN_USER || 'qoliber',
    adminPassword: process.env.ADMIN_PASSWORD || 'qoliber123',
    /**
     * Google Authenticator secret for the admin above, when the install enforces two-step.
     *
     * Empty means "this install does not challenge", and the auth setup skips the step rather than
     * failing, so a suite pointed at an install without two-step keeps working unchanged. Seed it
     * with `bin/magento security:tfa:google:set-secret <user> <secret>` and put the same secret in
     * `.env.playwright.local`, which is gitignored.
     */
    adminTotpSecret: process.env.ADMIN_TOTP_SECRET || '',
    /**
     * Google Authenticator secret shared by every demo role user, seeded and activated by
     * `fixtures/seed-roles.php` from the same variable. Empty means the roles fixture was run
     * without it, which only works on an install that does not enforce two-step.
     */
    demoTotpSecret: process.env.NEBULA_DEMO_TOTP_SECRET || '',
    /**
     * A second super-admin, used only by the passkey ceremony spec.
     *
     * That spec has to sign out and sign back in, and Magento's default
     * `admin/security/admin_account_sharing = 0` terminates a user's other sessions when that user
     * signs in again. Signing in as `adminUser` there invalidated the stored session every later
     * admin spec reuses, so the suite was green when that spec ran alone and red from that point on
     * when it did not. Seeded by `fixtures/seed.php`.
     */
    ceremonyAdminUser: process.env.CEREMONY_ADMIN_USER || 'qoliber_ceremony',
    ceremonyAdminPassword:
        process.env.CEREMONY_ADMIN_PASSWORD || process.env.ADMIN_PASSWORD || 'qoliber123',
    gridRoute: process.env.NEBULA_GRID_ROUTE || 'cms/page/',
    formNewRoute: process.env.NEBULA_FORM_NEW_ROUTE || 'cms/page/new/',
    /**
     * The Nebula email editor page (Qoliber_NebulaEmail). The bare route opens
     * the editor ready to author a new template; `emailEditorEditRoute(id)`
     * opens an existing DB template. Overridable so the suite can point at a
     * differently-mounted install.
     */
    emailEditorNewRoute: process.env.NEBULA_EMAIL_NEW_ROUTE || 'nebulaemail/editor/',
    emailEditorRoute: process.env.NEBULA_EMAIL_ROUTE || 'nebulaemail/editor/',
    /** The Email Header & Footer design page (Nebula_EmailTemplateEditor). */
    emailDesignRoute: process.env.NEBULA_EMAIL_DESIGN_ROUTE || 'nebulaemail/design',
    /**
     * The Nebula email BLOCK BUILDER page (`Nebula\EmailTemplateEditor\Block\Adminhtml\Builder`,
     * same module/route group as the design page above, distinct from the
     * classic source/preview editor at `emailEditorRoute`).
     */
    emailBuilderRoute: process.env.NEBULA_EMAIL_BUILDER_ROUTE || 'nebulaemail/builder/',
};

/** The block builder URL for an existing template id (or the default starter document when omitted). */
export function emailBuilderEditRoute(templateId?: number | string): string {
    const base = env.emailBuilderRoute.replace(/\/$/, '');
    return templateId === undefined || templateId === ''
        ? `${base}/index/`
        : `${base}/index/id/${templateId}/`;
}

/** The email editor URL for an existing template id (or the "new" editor when omitted). */
export function emailEditorEditRoute(templateId?: number | string): string {
    // Explicit `index` action: `editor/id/<n>` is parsed by Magento as
    // action=id (404); the editor's action is index with an id param.
    return templateId === undefined || templateId === ''
        ? env.emailEditorNewRoute
        : `${env.emailEditorRoute.replace(/\/$/, '')}/index/id/${templateId}/`;
}

/**
 * Build an absolute admin URL from a relative Magento route.
 *
 * Carries the route's secret key when the signed-in session's pages carry one. On a stock install
 * `admin/security/use_form_key` is 1, and a constructed admin URL without a key is redirected to
 * the Dashboard — with a 200 and a real page, so a spec asserting on the result asserts about the
 * Dashboard. That is why this suite previously required the setting to be turned off, which is a
 * config write on somebody's install rather than anything this repository can do (#242).
 *
 * The key comes from `admin-auth.setup.ts`, which records the session's form key and proves one
 * derived key against a link the admin rendered. Before that setup has run, or on an install with
 * the setting off, this returns exactly what it always did.
 *
 * A spec that signs in as its own user passes that user's `formKey`, since the key recorded by the
 * setup belongs to the shared admin session and is wrong for any other.
 *
 * @param {string} route
 * @param {string} [formKey] form key of the session that will follow the URL
 * @returns {string}
 */
export function adminUrl(route = '', formKey?: string): string {
    const cleaned = route.replace(/^\//, '');
    const recorded = readAdminSession();
    const session = formKey && recorded ? { ...recorded, formKey } : recorded;

    // NEBULA_ADMIN_URL_KEYS=off addresses the admin the way this suite did before #242, which is
    // what makes the difference measurable rather than argued: the same spec, the same install,
    // one variable. It is also the escape hatch if key derivation ever goes wrong on an install
    // nobody here has.
    if (process.env.NEBULA_ADMIN_URL_KEYS === 'off') {
        return `${env.adminUrl}/${cleaned}`;
    }

    if (!session || !session.keysOn || cleaned === '') {
        return `${env.adminUrl}/${cleaned}`;
    }

    // A route may carry a query string (`cms/page/?search=…`) and the key belongs to the PATH.
    // Without this the query became the action segment: the key was derived for an action called
    // "?search=zzz" and the URL asked for one, which is a 200 on the wrong screen rather than an
    // error. Caught by grid.spec.ts, which is the only spec that addresses a grid this way.
    const [pathPart, ...rest] = cleaned.split(/(?=[?#])/);
    const suffix = rest.join('');
    const key = secretKeyFor(session.formKey, pathPart);

    if (key === '') {
        return `${env.adminUrl}/${cleaned}`;
    }

    // THE ACTION HAS TO BE SPELLED OUT BEFORE ANYTHING IS APPENDED. Magento reads the third path
    // segment as the action, so `admin/dashboard` + `/key/<k>/` asks for the action named "key"
    // and answers 404 — not a redirect, not a denial, a plain 404 on a screen that exists. The
    // admin's own links always carry the action once a URL has parameters, and the key is a
    // parameter. Measured: without this, 66 of 140 swept routes 404'd and the sweep read it as
    // the routes being absent.
    const segments = pathPart.split('/').filter((segment) => segment !== '');

    while (segments.length < 3) {
        segments.push('index');
    }

    return `${env.adminUrl}/${segments.join('/')}/key/${key}/${suffix}`;
}
