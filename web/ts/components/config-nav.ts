/**
 * Config navigation — the section menu on the Configuration page.
 *
 * Two halves:
 *
 * - `Alpine.data('nebulaConfigNav')` is the accordion + search that has always
 *   run this menu. It used to live inline in `tabs.phtml` as a 35-line
 *   `<script>`; it is here now so it is typed and testable, and so the template
 *   contributes only translated strings and data (the lesson from the category
 *   navigation tree, OPEN-WAVES D4).
 *
 * - `Alpine.store('configNav')` owns whether the menu is showing. What that
 *   means depends on where the merchant put the menu
 *   (`nebula/theme/config_nav_position`):
 *
 *     sidebar   a fixed left column. Nothing to open; the store idles.
 *     rail      the same column, collapsed or expanded. A preference, so it
 *               persists per browser.
 *     toolbar   a dropdown under a button in the page toolbar. Transient:
 *               Escape and a click outside close it, and it never survives a
 *               page load, because a panel that reopens itself over the form
 *               you navigated to is in the way rather than helpful.
 *
 * The placement is decided server-side and read from the trigger block's
 * `data-nebula-config-nav-mode`, never from the body class that drives the CSS:
 * a styling class used as a JavaScript selector is invisible to every check we
 * have (OPEN-WAVES D6). The trigger and the menu live in different subtrees —
 * the page toolbar and the two-column container — which is why this is a store
 * and not a component, and why both ends are found by data attribute.
 */

export type ConfigNavMode = 'sidebar' | 'rail' | 'toolbar';

const MODES: ConfigNavMode[] = ['sidebar', 'rail', 'toolbar'];
const DEFAULT_MODE: ConfigNavMode = 'sidebar';

const RAIL_KEY = 'nebula.config.nav.rail';

const MODE_SELECTOR = '[data-nebula-config-nav-mode]';
const TRIGGER_SELECTOR = '[data-nebula-config-nav-trigger]';
const PANEL_SELECTOR = '[data-nebula-config-nav-panel]';

function isMode(value: string | null): value is ConfigNavMode {
    return !!value && (MODES as string[]).includes(value);
}

/** localStorage throws in private-mode Safari and when storage is full. */
function read(key: string): string | null {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
}

function write(key: string, value: string): void {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        /* a preference is a convenience; losing it is not an error */
    }
}

interface ConfigNavStore {
    mode: ConfigNavMode;
    /** Rail: the column is expanded. Toolbar: the dropdown is showing. */
    open: boolean;
    _bound: boolean;
    init(): void;
    toggle(): void;
    close(): void;
    sync(): void;
    anchor(): void;
}

export function createConfigNavStore(): ConfigNavStore {
    return {
        mode: DEFAULT_MODE,
        open: false,
        _bound: false,

        init(): void {
            const host = document.querySelector(MODE_SELECTOR);
            const declared = host ? host.getAttribute('data-nebula-config-nav-mode') : null;
            this.mode = isMode(declared) ? declared : DEFAULT_MODE;

            this.open = this.mode === 'rail' ? read(RAIL_KEY) !== 'collapsed' : false;
            this.sync();

            if (this.mode !== 'toolbar' || this._bound) {
                return;
            }
            this._bound = true;

            document.addEventListener('click', (event: MouseEvent) => {
                if (!this.open) {
                    return;
                }
                const target = event.target as Element | null;
                if (!target || typeof target.closest !== 'function') {
                    return;
                }
                if (target.closest(PANEL_SELECTOR) || target.closest(TRIGGER_SELECTOR)) {
                    return;
                }
                this.close();
            });

            document.addEventListener('keydown', (event: KeyboardEvent) => {
                if (event.key === 'Escape' && this.open) {
                    this.close();
                }
            });

            window.addEventListener('resize', () => {
                if (this.open) {
                    this.anchor();
                }
            });
        },

        toggle(): void {
            this.open = !this.open;
            if (this.mode === 'rail') {
                write(RAIL_KEY, this.open ? 'expanded' : 'collapsed');
            }
            if (this.mode === 'toolbar' && this.open) {
                this.anchor();
            }
            this.sync();
        },

        close(): void {
            if (!this.open) {
                return;
            }
            this.open = false;
            if (this.mode === 'rail') {
                write(RAIL_KEY, 'collapsed');
            }
            this.sync();
        },

        /**
         * The dropdown is `position: fixed` (the filter-popover precedent): the
         * menu lives inside the two-column container, which scrolls and clips,
         * so an absolutely-positioned panel would be cut off. Fixed means the
         * offsets have to come from the trigger's rect.
         */
        anchor(): void {
            const trigger = document.querySelector(TRIGGER_SELECTOR) as HTMLElement | null;
            if (!trigger) {
                return;
            }
            const rect = trigger.getBoundingClientRect();
            const root = document.documentElement;
            root.style.setProperty('--nebula-config-nav-top', `${Math.round(rect.bottom + 8)}px`);
            root.style.setProperty('--nebula-config-nav-left', `${Math.round(rect.left)}px`);
        },

        /**
         * On `<body>`, not the root element: the placement arrives as a body
         * class (`addBodyClass` can only write there), and every CSS rule needs
         * placement and state on the same element to combine them.
         */
        sync(): void {
            document.body.setAttribute('data-config-nav-open', this.open ? 'true' : 'false');
        },
    };
}

interface ConfigNavSection {
    label: string;
    url: string;
    active: boolean;
}

interface ConfigNavTab {
    label: string;
    hasActive: boolean;
    sections: ConfigNavSection[];
}

interface ConfigNavConfig {
    tabs: ConfigNavTab[];
}

interface ConfigNavState {
    tabs: ConfigNavTab[];
    mobileOpen: boolean;
    search: string;
    openTabs: number[];
    readonly searching: boolean;
    toggle(index: number): void;
    isOpen(index: number): boolean;
    isTabVisible(index: number): boolean;
    isSectionVisible(label: string): boolean;
}

export function createConfigNav(config: ConfigNavConfig): ConfigNavState {
    const tabs = config?.tabs || [];

    return {
        tabs: tabs,
        // Mobile disclosure is local to this page; the desktop rail preference
        // belongs to configNav and must survive a phone/tablet resize intact.
        mobileOpen: false,
        search: '',
        // Open the group holding the section being edited, so arriving on a
        // page shows you where you are.
        openTabs: tabs.reduce<number[]>(
            (acc, tab, i) => (tab.hasActive ? acc.concat(i) : acc),
            [],
        ),

        // Every getter and method reads through `this`, never a closed-over
        // object: Alpine tracks dependencies on proxy reads, and a getter that
        // reads the raw object registers none (OPEN-WAVES D13).
        get searching(): boolean {
            return this.search.length > 1;
        },

        toggle(index: number): void {
            if (this.searching) {
                return;
            }
            const at = this.openTabs.indexOf(index);
            if (at > -1) {
                this.openTabs.splice(at, 1);
            } else {
                this.openTabs.push(index);
            }
        },

        isOpen(index: number): boolean {
            return this.openTabs.includes(index) || this.searching;
        },

        isTabVisible(index: number): boolean {
            if (!this.searching) {
                return true;
            }
            const needle = this.search.toLowerCase();
            const tab = this.tabs[index];
            return !!tab && tab.sections.some((s) => s.label.toLowerCase().includes(needle));
        },

        isSectionVisible(label: string): boolean {
            if (!this.searching) {
                return true;
            }
            return label.toLowerCase().includes(this.search.toLowerCase());
        },
    };
}

export function registerConfigNav(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.store('configNav', createConfigNavStore());
        window.Alpine.data('nebulaConfigNav', (config: ConfigNavConfig) => createConfigNav(config));
    });
}
