/**
 * Nebula — js/theme stand-in.
 *
 * Why this file has to exist at all
 * --------------------------------
 * Magento_Theme's adminhtml requirejs-config.js lists `js/theme` in its global
 * `deps`. That config is module level, so it applies to every adminhtml theme,
 * but the file it names ships only inside the Magento/backend theme. Nebula is
 * deliberately standalone with no <parent> in theme.xml (adding one has broken
 * the menu and styling before), so `js/theme` resolved to nothing: every admin
 * page 404'd on it, the server returned the fallback as text/plain, and RequireJS
 * logged `Uncaught Error: Script error for "js/theme"` on load.
 *
 * The module name is therefore not ours to remove, only to satisfy. This file is
 * the smallest thing that satisfies it.
 *
 * Why it is empty
 * ---------------
 * Core's version is 668 lines that define six jQuery UI widgets
 * (globalNavigation, globalSearch, modalPopup, useDefault, loadingPopup,
 * collapsable) and then binds `.collapse` disclosure and a keyboard handler.
 * Every one of those is the old Magento admin chrome that Nebula replaces:
 * Nebula owns its sidebar and search, uses native <dialog> for modals, native
 * <details> for disclosure, and its own loader. Reproducing them, even as inert
 * jQuery widgets, would pull jQuery UI back into the theme for no behaviour.
 * Nebula's rule is native HTML first, Alpine only for real reactive state, so
 * there is nothing here to port to Alpine either. The right shape is nothing.
 *
 * Consequence, stated plainly
 * ---------------------------
 * The six widget names stay undefined. Legacy admin pages that still call them
 * (product custom options, bundle options, swatches, category tree, newsletter
 * preview, tax import/export) do not get them. That is not a regression: with
 * `js/theme` 404ing, they never loaded before this file either. Those surfaces
 * get Nebula components as they are migrated, not the legacy widgets revived.
 *
 * Is this file still needed? Yes. Audited 2026-08-22 (phase 6.2)
 * -------------------------------------------------------------
 * The question was fair: `js/theme` is only ever asked for BY RequireJS, through
 * Magento_Theme's global `deps`, and after phase 5 no admin page bootstraps
 * RequireJS unconditionally. So on every ordinary screen this file is now dead.
 *
 * It is not dead on the one screen that still boots it. New Shipment for an order
 * whose carrier can create shipping labels loads the real bootstrap so core's
 * packaging dialog works, and that page requests `js/theme.js` like any other
 * RequireJS page does. Measured in a browser rather than argued: order set to
 * `ups_GND`, network tab shows `js/theme.js` returning 200, and no
 * `Script error for "js/theme"`. Delete this file and that 404, and the console
 * error that goes with it, come back on exactly the page we least want noise on.
 *
 * It also costs nothing where it is not used: with no RequireJS, nothing requests
 * it at all.
 *
 * So: keep it until the packaging dialog is converted and the last bootstrap goes.
 * That is the same 1.1 blocker tracked in
 * docs-repo:nebula-admin/modernization/requirejs/P5-P7-PLAN.md, and this file is
 * one of the things that should be re-checked when it is closed.
 */

define('js/theme', [], function () {
    'use strict';

    // Intentionally empty. See the header.
});
