import * as fs from 'fs';
import * as path from 'path';
import { ADMIN_SCREENS } from './admin-screens';

/**
 * Every admin route this install can be asked to enumerate, discovered rather than typed out.
 *
 * WHY THIS EXISTS
 *
 * The sweep used to run over 33 hand-listed screens out of the 236 Nebula claims. That is 14
 * percent, and a hand-written list is exactly the shape of coverage that reads as thorough and is
 * not: it can only contain screens somebody thought of, and every defect this work has found was
 * on a screen nobody thought of. Worse, a hand list never goes stale loudly — a new admin screen
 * simply never appears in it, and the report stays green while covering less.
 *
 * So the list comes from the tree instead, from the two places the tree already declares its
 * screens:
 *
 *   1. `etc/adminhtml/menu.xml` in every installed module. Every `<add ... action="..."/>` is,
 *      by definition, a screen a merchant can reach by clicking.
 *   2. The `"url"` values in Nebula's own grid and form definitions. These add the screens that
 *      have no menu entry of their own — most of the `new` pages sit behind an Add New button.
 *
 * Plus `ADMIN_SCREENS`, kept as a curated supplement rather than deleted, because it holds the
 * screens neither source can name: anything needing a record id (`sales/order/view/order_id/61`)
 * or a type parameter (`catalog/product/new/set/4/type/simple`).
 *
 * WHY THE ACTION NAMES ARE AN ALLOWLIST AND NOT A DENYLIST
 *
 * This list is fed to a sweep that issues a GET to every entry. Plenty of admin routes MUTATE on
 * GET — `catalog_rule/promo_catalog/applyRules`, `admin/cache/flushSystem`, any `massDelete`,
 * `reports/report_statistics/refreshLifetime` — and the definitions are full of them, because a
 * definition's `url` is as often a button target as a screen. A denylist of the dangerous ones is
 * a list that is wrong the first time someone adds a verb nobody thought of, and being wrong here
 * means the test suite deletes a merchant's data.
 *
 * So: only the action names below are ever swept, and a route with any other verb is dropped and
 * counted. That undercounts coverage on purpose. Undercounting is the safe direction.
 */

/**
 * Action names a DEFINITION url may carry and still be swept. Anything else is dropped.
 *
 * This does not apply to menu entries, and the asymmetry is the whole point. A menu entry is a
 * screen by construction — it is a thing a merchant clicks to look at something, and Magento does
 * not hang `massDelete` off the navigation. A definition's `url` is as often a button target as a
 * screen, and the definitions on this install declare `adminhtml/cache/flushAll`,
 * `indexer/indexer/massInvalidate`, `sales_rule/promo_quote/couponsMassDelete` and
 * `reports/report_statistics/refreshLifetime` — every one of which mutates on GET.
 *
 * Applying this list to menu entries too was the first version, and it silently dropped 25
 * screens: every report under Reports, review moderation, search term report, tax import/export,
 * role editing. The sweep reported 108 routes and a clean run while never once loading the
 * Reports section, which carries 9 of the static gate's inert buttons.
 */
const READ_ONLY_ACTIONS = new Set(['index', 'new', 'add', 'edit', 'view', 'grid', 'list', 'show']);

/** Where the module tree lives, or null when this checkout has no Magento around it. */
export function magentoRoot(): string | null {
    let here = path.resolve(__dirname);
    while (here !== path.dirname(here)) {
        here = path.dirname(here);
        if (fs.existsSync(path.join(here, 'app/etc/env.php')) && fs.existsSync(path.join(here, 'vendor'))) {
            return here;
        }
    }
    return null;
}

/**
 * Expand a fixed-depth `*` pattern by reading directories.
 *
 * Not a glob library, and not `fs.glob`, because both of those skip symlinked directories by
 * default. This estate installs its own packages as Composer path repositories, so
 * `vendor/qoliber/*` is forty symlinks — and a sweep that cannot see Nebula's own menu entries is
 * a sweep of core wearing Nebula's name. `fs.existsSync` and `readdirSync` follow symlinks, which
 * is what makes this work.
 */
function expand(root: string, pattern: string): string[] {
    let found = [root];
    for (const segment of pattern.split('/')) {
        const next: string[] = [];
        // A `*.json` tail lists files; a bare `*` descends into directories. Both are needed:
        // menu patterns end in a literal filename, definition patterns end in an extension. The
        // first version of this function handled `*` and literals only, so `*.json` was joined on
        // as if it were a directory name, matched nothing, and reported zero definition routes
        // while looking exactly like a correct answer. 271 files, silently.
        const suffix = segment.startsWith('*.') ? segment.slice(1) : null;
        for (const base of found) {
            if (segment !== '*' && !suffix) {
                const full = path.join(base, segment);
                if (fs.existsSync(full)) next.push(full);
                continue;
            }
            let entries: fs.Dirent[];
            try {
                entries = fs.readdirSync(base, { withFileTypes: true });
            } catch {
                continue;
            }
            for (const entry of entries) {
                if (entry.name.startsWith('.')) continue;
                const full = path.join(base, entry.name);
                let stat: fs.Stats;
                try {
                    // statSync, not the Dirent: this estate installs its own packages as Composer
                    // path repositories, so `vendor/qoliber` is forty symlinks and `isDirectory()`
                    // on the Dirent answers about the link.
                    stat = fs.statSync(full);
                } catch {
                    continue; // a broken symlink is not a module
                }
                if (suffix) {
                    if (stat.isFile() && entry.name.endsWith(suffix)) next.push(full);
                } else if (stat.isDirectory()) {
                    next.push(full);
                }
            }
        }
        found = next;
    }
    return found;
}

const ROUTE_PATTERNS = [
    'vendor/*/*/etc/adminhtml/routes.xml',
    'vendor/*/*/code/*/*/etc/adminhtml/routes.xml',
    'app/code/*/*/etc/adminhtml/routes.xml',
];

const MENU_PATTERNS = [
    'vendor/*/*/etc/adminhtml/menu.xml',
    'vendor/*/*/code/*/*/etc/adminhtml/menu.xml',
    'app/code/*/*/etc/adminhtml/menu.xml',
];

const DEFINITION_PATTERNS = [
    'vendor/*/*/view/adminhtml/*/*.json',
    'vendor/*/*/code/*/*/view/adminhtml/*/*.json',
    'app/code/*/*/view/adminhtml/*/*.json',
];

/**
 * Route id -> front name, from every `etc/adminhtml/routes.xml` on the install.
 *
 * A menu entry's `action` is a ROUTE ID path, not a URL path, and `Backend\Model\Menu\Item`
 * hands it to the URL builder to be resolved. On a stock install exactly one id differs from its
 * front name — `adminhtml` is served at `admin` — and that one covers every screen Magento_Backend
 * owns: system config, users, roles, variables, stores, themes, widgets, url rewrites. Requesting
 * them unresolved returns a clean 404, so the first run of this sweep reported thirteen of the
 * admin's most important screens as unreachable and looked like an honest coverage report.
 *
 * Read rather than hardcoded, because a third-party module is free to declare its own alias and
 * `admin` itself is configurable.
 */
function frontNames(root: string): Map<string, string> {
    const map = new Map<string, string>();
    for (const pattern of ROUTE_PATTERNS) {
        for (const file of expand(root, pattern)) {
            const xml = fs.readFileSync(file, 'utf8');
            for (const m of xml.matchAll(/<route\b[^>]*\bid="([^"]+)"[^>]*\bfrontName="([^"]+)"/g)) {
                map.set(m[1], m[2]);
            }
        }
    }
    return map;
}

/**
 * `front[/controller[/action]]` -> the route to request, or null when it must not be swept.
 *
 * `trusted` is true for menu entries, which are screens by construction and keep their verb
 * whatever it is; false for definition urls, which are filtered by `READ_ONLY_ACTIONS`.
 */
function normalise(action: string, fronts: Map<string, string>, trusted: boolean): string | null {
    const parts = action.replace(/^\/+|\/+$/g, '').split('/').filter(Boolean);
    if (parts.length < 1 || parts.length > 3) return null;
    if (parts.length === 3 && !trusted && !READ_ONLY_ACTIONS.has(parts[2])) return null;
    parts[0] = fronts.get(parts[0]) ?? parts[0];
    // A shorter action is core's own shorthand for the missing segments, which default to `index`.
    return `${parts.join('/')}/`;
}

export type RouteSource = 'menu' | 'definition' | 'curated';
export type Route = {
    route: string;
    source: RouteSource;
    from: string;
    /**
     * The `dependsOnConfig` path a menu entry declares, when it has one.
     *
     * Core hides such an entry when the flag is off, and the controller behind it usually
     * `forward('noroute')`s as well — `pagebuilder/template` 404s on this install because
     * `cms/pagebuilder/enabled` is 0, Nebula's page builder being on instead. That is correct
     * behaviour, and a sweep that cannot tell it apart from a broken route either reports a false
     * failure or gets an allowlist entry that is really about one install's config.
     *
     * Carrying the flag makes the distinction structural instead. It is also the plan's
     * "a feature switched off by config, so untested" handshake, now visible: the route is named,
     * counted, and reported as unswept with the flag that turned it off.
     */
    dependsOnConfig?: string;
};

/** Every route worth asking for, deduplicated, with where it came from. */
export function enumerateRoutes(): { routes: Route[]; dropped: string[]; root: string | null } {
    const root = magentoRoot();
    if (!root) return { routes: [], dropped: [], root: null };

    const fronts = frontNames(root);
    const seen = new Map<string, Route>();
    const dropped = new Set<string>();

    const offer = (raw: string, source: RouteSource, from: string, dependsOnConfig?: string) => {
        const route = normalise(raw, fronts, source === 'menu');
        if (!route) {
            dropped.add(`${raw} (${source})`);
            return;
        }
        if (!seen.has(route)) seen.set(route, { route, source, from, dependsOnConfig });
    };

    for (const pattern of MENU_PATTERNS) {
        for (const file of expand(root, pattern)) {
            const xml = fs.readFileSync(file, 'utf8');
            for (const m of xml.matchAll(/<add\b[^>]*?\/>/g)) {
                const node = m[0];
                const action = node.match(/\baction="([^"]+)"/);
                if (!action) continue;
                const depends = node.match(/\bdependsOnConfig="([^"]+)"/);
                offer(action[1], 'menu', path.relative(root, file), depends?.[1]);
            }
        }
    }

    for (const pattern of DEFINITION_PATTERNS) {
        for (const file of expand(root, pattern)) {
            let json: string;
            try {
                json = fs.readFileSync(file, 'utf8');
            } catch {
                continue;
            }
            for (const m of json.matchAll(/"url"\s*:\s*"([a-z0-9_]+\/[a-z0-9_]+(?:\/[a-zA-Z0-9_]+)?)"/g)) {  // eslint-disable-line
                offer(m[1], 'definition', path.relative(root, file));
            }
        }
    }

    for (const [name, route] of ADMIN_SCREENS) {
        // Curated entries carry ids and query segments, so they bypass `normalise` entirely.
        if (!seen.has(route)) seen.set(route, { route, source: 'curated', from: name });
    }

    return {
        routes: [...seen.values()].sort((a, b) => a.route.localeCompare(b.route)),
        dropped: [...dropped].sort(),
        root,
    };
}
