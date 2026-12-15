import type { Page } from '@playwright/test';

/**
 * The page-level detectors, in one place because two specs ask them of different route sets.
 *
 * `admin-inline-handler-sweep` asks about the 33 curated screens and holds a tight ratchet on
 * them. `admin-route-sweep` asks about every route the tree can name. Same questions, different
 * populations, and the answers are not interchangeable — which is exactly why the code has to be,
 * or the two specs drift into asking subtly different things and neither number means anything.
 */

/**
 * The tag `root.phtml`'s require()/define() shim puts on its warnings, and the only thing either
 * browser sweep should count as a dead `require()`.
 *
 * Both sweeps used to match on the bare string `[Nebula]`. That was correct exactly as long as the
 * require shim was the only thing in `root.phtml` warning, and phase 3.1 ended that: the
 * `toggleValueElements` / `Fieldset` / `fireEvent` stubs now warn too, tagged `[inert-shim]`. Under
 * the old filter every one of those would have been added to the dead-require inventory and pushed
 * a ratchet over its baseline for a reason that has nothing to do with `require()`.
 *
 * A shared constant rather than a literal in each spec, for the reason the 33-screen list was
 * moved here: two copies of the same string, kept in two files, are one edit away from measuring
 * two different things while both reports still read as complete.
 */
export const DEAD_REQUIRE_TAG = '[dead-require]';

/** Roots that are not page globals and cannot be resolved from outside the handler. */
export const UNRESOLVABLE_ROOTS = ['this', 'event', 'arguments'];

export type HandlerFinding = { where: string; chain: string; statement: string };

/**
 * Every call in every inline handler whose leading reference does not resolve to a function on
 * `window`.
 *
 * Runs in the page rather than over `page.content()` so the check asks the live global object,
 * which is the only thing that answers the actual question: would this click throw.
 *
 * Reads two places, because core writes handlers two ways: `on*` attributes, and the
 * `function eventListenerXXXX () { ... }` bodies `SecureHtmlRenderer` emits as inline scripts.
 * Every `Magento\Ui\Component\Control\Button` with an `on_click` takes the second path and has no
 * on* attribute at all. Checking `element.onclick` is not an alternative: the property is always a
 * function and the missing global is inside its body.
 *
 * TRAP, paid for once already: do NOT try to skip handlers "inside an Alpine component". Nebula
 * puts `x-data` on `<body>`, so that test excludes the entire page and the detector reports zero.
 */
export async function missingGlobals(page: Page, skipRoots = UNRESOLVABLE_ROOTS): Promise<HandlerFinding[]> {
    return page.evaluate((roots) => {
        /** Split on `;` at depth zero, outside strings. */
        function statements(source: string): string[] {
            const out: string[] = [];
            let depth = 0;
            let quote = '';
            let current = '';
            for (let i = 0; i < source.length; i++) {
                const ch = source[i];
                if (quote) {
                    current += ch;
                    if (ch === '\\') { current += source[++i] ?? ''; continue; }
                    if (ch === quote) quote = '';
                    continue;
                }
                if (ch === '"' || ch === "'" || ch === '`') { quote = ch; current += ch; continue; }
                if ('([{'.includes(ch)) depth++;
                if (')]}'.includes(ch)) depth--;
                if (ch === ';' && depth === 0) { out.push(current); current = ''; continue; }
                current += ch;
            }
            out.push(current);
            return out.map((s) => s.trim()).filter(Boolean);
        }

        /** The dotted reference a statement calls, or null when it is not a plain call. */
        function calledChain(statement: string): string | null {
            const text = statement.trim().replace(/^javascript:\s*/i, '').replace(/^return\s+/, '').trim();
            const match = text.match(/^([A-Za-z_$][\w$]*(?:\.[A-Za-z_$][\w$]*)*)\s*\(/);
            return match ? match[1] : null;
        }

        /** Whether the dotted reference resolves to something callable on `window`. */
        function resolves(chain: string): boolean {
            let value: unknown = window;
            for (const step of chain.split('.')) {
                if (value === null || value === undefined) return false;
                value = (value as Record<string, unknown>)[step];
            }
            return typeof value === 'function';
        }

        const found: { where: string; chain: string; statement: string }[] = [];

        const consider = (source: string, where: string) => {
            for (const statement of statements(source)) {
                const chain = calledChain(statement);
                if (!chain) continue;
                if (roots.includes(chain.split('.')[0])) continue;
                if (resolves(chain)) continue;
                found.push({ where, chain, statement: statement.slice(0, 120) });
            }
        };

        for (const element of Array.from(document.querySelectorAll('*'))) {
            for (const attribute of Array.from(element.attributes)) {
                if (!/^on[a-z]+$/i.test(attribute.name)) continue;
                const id = element.id ? `#${element.id}` : element.tagName.toLowerCase();
                consider(attribute.value, `${id}[${attribute.name}]`);
            }
        }

        for (const script of Array.from(document.querySelectorAll('script:not([src])'))) {
            const source = script.textContent || '';
            for (const wrapper of source.matchAll(/function\s+eventListener\w+\s*\(\)\s*\{([\s\S]*?)\n\s*\}/g)) {
                consider(wrapper[1], 'SecureHtmlRenderer listener');
            }
        }

        return found;
    }, skipRoots);
}

export type InertButton = { where: string; event: string };

/**
 * Buttons still carrying a `data-mage-init` button event, which nothing on a Nebula page reads.
 *
 * The third silent failure mode, and the only one of the three that IS visible at runtime. A
 * dropped `onclick` leaves nothing in the DOM and needs the static gate; a handler naming a
 * missing global is caught above. This one is the middle case: the attribute survives into the
 * page in full, and the RequireJS that used to act on it is gone, so it is a note to nobody.
 *
 * Nebula's own markup is at zero `data-mage-init` and the `no-requirejs` gate keeps it there, so
 * every hit here is core's markup rendered inside a Nebula page — almost always
 * `Magento_Ui::control/button/default.phtml`, which Nebula does not override.
 *
 * `testConnection` is excluded because `ts/components/test-connection.ts` genuinely reads that
 * payload and binds a native handler. It is the one attribute on the page with a reader.
 */
export async function inertMageInitButtons(page: Page): Promise<InertButton[]> {
    return page.evaluate(() => {
        const found: { where: string; event: string }[] = [];
        for (const element of Array.from(document.querySelectorAll('[data-mage-init]'))) {
            let payload: Record<string, { event?: string }>;
            try {
                payload = JSON.parse(element.getAttribute('data-mage-init') || '{}');
            } catch {
                continue;
            }
            const event = payload?.button?.event;
            if (!event) continue;
            const id = element.id ? `#${element.id}` : element.tagName.toLowerCase();
            found.push({ where: id, event });
        }
        return found;
    });
}

export type InertShimCall = { where: string; name: string; statement: string };

/**
 * The globals `root.phtml` stubs, still being CALLED by markup on the page.
 *
 * The fourth silent failure mode, and the one the other three detectors are structurally unable
 * to see. `missingGlobals` above asks whether the leading reference resolves to a function on
 * `window`. A no-op stub makes it resolve. So the very shim that stops the page throwing is also
 * what hides the missing feature from the only runtime detector that could have found it — the
 * call is reported as fine, and the feature is absent.
 *
 * Phase 3.1 made each stub warn when it is called. That is the right thing for someone with the
 * console open, and it is worth nothing to a sweep: every one of these is reached by a CLICK, and
 * a sweep that loads 129 pages never clicks anything. What a sweep CAN see is the call sitting in
 * the markup, waiting. That is what this counts.
 *
 * Measured 2026-08-22 across all 129 swept routes: ZERO. Nebula replaced every renderer that
 * emitted one — config inherit checkboxes are `nebula-inherit-checkbox` with an Alpine handler,
 * and Nebula's `Magento_Config` `edit.phtml` and `array.phtml` overrides dropped the rest. So this
 * is a ratchet at zero over a class that is currently empty, which is the cheapest moment to
 * install one: the number cannot be argued with later.
 *
 * The definition block in `root.phtml` names every stub and would match itself. It is excluded by
 * the tag it prints rather than by line numbers or a regex over its shape, because it is the one
 * script on the page guaranteed to carry that string.
 */
export async function inertShimCallers(page: Page): Promise<InertShimCall[]> {
    return page.evaluate(() => {
        const NAMES = ['toggleValueElements', 'Fieldset.toggleCollapse', 'Fieldset.applyCollapse', 'fireEvent'];
        const found: { where: string; name: string; statement: string }[] = [];

        const consider = (source: string, where: string) => {
            for (const name of NAMES) {
                const at = source.indexOf(name + '(');
                if (at === -1) continue;
                found.push({ where, name, statement: source.slice(at, at + 120) });
            }
        };

        for (const element of Array.from(document.querySelectorAll('*'))) {
            for (const attribute of Array.from(element.attributes)) {
                if (!/^on[a-z]+$/i.test(attribute.name)) continue;
                const id = element.id ? `#${element.id}` : element.tagName.toLowerCase();
                consider(attribute.value, `${id}[${attribute.name}]`);
            }
        }

        for (const script of Array.from(document.querySelectorAll('script:not([src])'))) {
            const source = script.textContent || '';
            if (source.includes('[inert-shim]')) continue; // root.phtml's own definition block
            consider(source, 'inline script');
        }

        return found;
    });
}

export type DroppedHandler = { where: string; kind: 'onclick' | 'data'; detail: string };

/**
 * Core buttons whose handler `widget/button.phtml` discarded, as the template itself reports them.
 *
 * The fifth mode, and the one phase 2 said a browser could never see: "a core `onclick` that
 * `widget/button.phtml` drops leaves nothing in the DOM and is unreachable from a browser on every
 * one of these 129 routes. The static gate remains the only thing that can see that class." Phase
 * 3.2 ends that by having the template leave a mark where the handler used to be.
 *
 * `data-nebula-dropped-onclick` carries the expression the template did not understand.
 * `data-nebula-dropped-data` carries the `data-*` keys the block asked for and the template does
 * not render. Both are developer mode only, and both are deliberately attributes rather than a
 * `console.warn`: there are 134 baselined sites, and a warning on each would be noise on the same
 * console this sweep asserts on, muted within a week. An attribute is countable.
 *
 * What this measures that `check_inert_buttons.py` cannot: whether the screen renders at all. The
 * baseline reasons from definitions on disk, and exactly one of its 93 files records having been
 * opened — its own header calls the rest "believed replaced" and names that the coverage gap. A
 * site that never reaches a browser cannot appear here, so the two numbers together say which of
 * the 134 are live.
 */
export async function droppedHandlerButtons(page: Page): Promise<DroppedHandler[]> {
    return page.evaluate(() => {
        const found: { where: string; kind: 'onclick' | 'data'; detail: string }[] = [];
        for (const element of Array.from(document.querySelectorAll(
            '[data-nebula-dropped-onclick], [data-nebula-dropped-data]',
        ))) {
            // A `Widget\Button` with no id of its own gets `id_` plus a fresh random string on
            // EVERY render, so an id is not a stable name for a button. Two of the sixteen found
            // on 2026-08-22 are that shape. Counting is unaffected, but any report keyed on the
            // raw id churns between runs and can never be diffed, so the random half is dropped
            // and the button's label carries the identity instead.
            const anonymous = /^id_[A-Za-z0-9]{16,}$/.test(element.id);
            const name = element.id && !anonymous ? `#${element.id}` : element.tagName.toLowerCase();
            const label = (element.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 40);
            const where = label ? `${name} "${label}"` : name;

            const onclick = element.getAttribute('data-nebula-dropped-onclick');
            const data = element.getAttribute('data-nebula-dropped-data');
            if (onclick) found.push({ where, kind: 'onclick', detail: onclick.slice(0, 120) });
            if (data) found.push({ where, kind: 'data', detail: data });
        }
        return found;
    });
}

export type LegacyGrid = { where: string; why: string };

/**
 * Legacy `Widget\Grid` markup still rendering on a page.
 *
 * `RemoveLegacyGridBlocks` blanks a `Widget\Grid\Container` once a Nebula grid is on the page, so
 * a converted screen shows nothing of the old one. A vendor route whose handle was never
 * overridden still renders it in full, and that is invisible from this repository because the
 * markup belongs to core. #106 lived there for a month.
 *
 * The marks are taken from the templates that emit them, and each was watched fire against a real
 * legacy grid before being trusted — `adminhtml_notification_index`'s override was pulled, the
 * page reloaded, and the results read:
 *
 *   - `[data-grid-id]` is written by Nebula's OWN `widget/grid.phtml` override, which is what a
 *     legacy `Widget\Grid` renders through on this estate. It read `notificationGrid`. This is the
 *     reliable one, and it is also the reason a legacy grid is not obvious by eye here: it comes
 *     out wearing `nebula-panel` and `nebula-grid__table` like everything else.
 *   - `admin__grid-massaction` is written by `widget/grid/massaction.phtml`, which Nebula does not
 *     override. It read `notificationGrid_massaction`. This is the one that matters most: that
 *     block carries the Submit whose handler `widget/button.phtml` drops, so a page showing it has
 *     a control that cannot run.
 *   - `admin__data-grid-wrap-static` is core's own wrapper. It did NOT fire, and cannot while the
 *     `widget/grid.phtml` override exists. Kept as the net for the day that override goes, not
 *     counted on today.
 *
 * `admin__data-grid-wrap-static` also appears in two configurable-product wizard templates, which
 * is part of why the sweep using this is pointed at superseded vendor routes rather than at every
 * admin screen — see the spec.
 */
export async function legacyGrids(page: Page): Promise<LegacyGrid[]> {
    return page.evaluate(() => {
        const marks: [string, string][] = [
            ['[data-grid-id]', 'Widget\\Grid'],
            ['.admin__grid-massaction', 'Widget\\Grid\\Massaction'],
            ['.admin__data-grid-wrap-static', 'Widget\\Grid (core wrapper)'],
        ];
        const found: { where: string; why: string }[] = [];

        for (const [selector, why] of marks) {
            for (const element of Array.from(document.querySelectorAll(selector))) {
                found.push({ where: element.id ? `#${element.id}` : selector, why });
            }
        }
        return found;
    });
}
