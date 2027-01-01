/**
 * The admin screens the legacy sweeps load.
 *
 * This list used to live inside `admin-legacy-require-sweep.spec.ts`. It moved here when a second
 * sweep needed the same screens, because two hand-written lists that are supposed to be the same
 * list diverge the first time someone adds a screen to one of them — and a sweep that quietly
 * covers less than its sibling is exactly the "looks thorough and is not" shape this work keeps
 * finding.
 *
 * It is STILL a hand-written list of 35 out of the 236 screens Nebula claims, which is 15 percent.
 * Phase 2 of docs-repo:nebula-admin/modernization/silent-failures/PLAN.md replaces it with routes
 * enumerated from the admin menu XML. Until then, read any green run from these two specs as "the
 * 35 screens below are clean", never as "the admin is clean".
 */
/**
 * Did the browser actually land on the screen that was asked for?
 *
 * A status check cannot answer this. Core redirects an unknown entity to its GRID and answers
 * 200 while doing it, so three entries here measured the order grid under three other names
 * for as long as the sweeps have existed, and the baseline counted them as covered screens.
 * Status catches a route that is GONE; this catches a route that quietly became a different
 * page, which is the failure that looks like success.
 *
 * Compared as paths, after dropping Magento's `/key/<hash>` suffix and the admin front name,
 * because the front name differs per install and the key changes per session.
 *
 * @param {string} route The route requested, as listed in ADMIN_SCREENS.
 * @param {string} landedUrl The URL the browser ended on.
 * @returns {boolean} True when the landed path still is the requested screen.
 */
export function routeReached(route: string, landedUrl: string): boolean {
    const strip = (s: string): string => s
        .replace(/\/key\/[^/]+\/?$/, '/')
        .replace(/^\/+|\/+$/g, '');

    let landedPath: string;
    try {
        landedPath = new URL(landedUrl).pathname;
    } catch {
        return false;
    }

    // Drop the admin front name, which is the first segment and install-specific.
    const landed = strip(landedPath).split('/').slice(1).join('/');
    const wanted = strip(route);

    // `sales/order/view/order_id/1` vs a bounce to `sales/order/index`: the wanted path is no
    // longer a prefix, which is exactly the case this exists for. Magento appending `index` to
    // a controller-only route (`customer/index` -> `customer/index/index`) still passes.
    return landed === wanted
        || landed.startsWith(`${wanted}/`)
        || `${landed}/`.startsWith(`${wanted}/`);
}

/** Orders that fixtures/seed-orders.php prints; the defaults are a Luma sample install's. */
const ORDER_ID = process.env.SWEEP_ORDER_ID || '1';
const CREDITMEMO_ORDER_ID = process.env.SWEEP_CREDITMEMO_ORDER_ID || '156';

export const ADMIN_SCREENS: [string, string][] = [
    ['dashboard', 'admin/dashboard/'],
    ['sales order grid', 'sales/order/'],
    // ORDER IDS ARE FIXTURES, AND THEY WERE WRONG.
    //
    // Until 2026-09-20 four entries here named orders that do not exist on the target
    // install: 61 (three entries) and 62 (one). Orders run 1-7 and 128-157, with nothing
    // between 8 and 127, so 61 and 62 were never there.
    //
    // The three order-61 entries still PASSED, which is the part worth remembering: core
    // redirects a missing order to the order GRID and answers 200, and the sweep only
    // failed a screen on status >= 400. So `order view`, `invoice new` and `shipment new`
    // measured the order grid three times under three different names, and the baseline
    // counted those phantom rows. `checkRouteReached()` in the sweeps now asserts the
    // landed URL, so a redirect to a real page can no longer masquerade as coverage.
    //
    // Order 62 was the visible half: a credit memo refunds an invoice, and the screen
    // 404s without one — but the 404 was "no such order", not "an order lacking an
    // invoice", which is what #366 originally claimed. Order 156 has a paid, partially
    // refunded invoice, so it renders.
    //
    // If these 404 again after a reseed, re-point them at orders that exist on the target
    // install rather than assuming a route broke. Verified 2026-09-20 against nebula-dev.
    ['order view', `sales/order/view/order_id/${ORDER_ID}/`],
    ['order create', 'sales/order_create/index/'],
    ['invoice new', `sales/order_invoice/new/order_id/${ORDER_ID}/`],
    ['creditmemo new', `sales/order_creditmemo/new/order_id/${CREDITMEMO_ORDER_ID}/`],
    ['shipment new', `admin/order_shipment/new/order_id/${ORDER_ID}/`],
    ['product grid', 'catalog/product/'],
    ['product new', 'catalog/product/new/set/4/type/simple/'],
    ['category', 'catalog/category/'],
    ['customer grid', 'customer/index/'],
    ['cms page grid', 'cms/page/'],
    ['cms page new', 'cms/page/new/'],
    ['cms block new', 'cms/block/new/'],
    ['tax rate new', 'tax/rate/add/'],
    ['system config', 'admin/system_config/'],
    // Explicit sections, not the bare index: `system_config/` redirects to whichever section
    // was last viewed, so it is a non-deterministic witness. The `js` container's dead-require
    // riders live on the `adminhtml_system_config_edit` handle and so appear on every section;
    // payment is the one #327 named, general is a plain section that carries the same riders.
    ['system config payment', 'admin/system_config/edit/section/payment/'],
    ['system config general', 'admin/system_config/edit/section/general/'],
    ['currency rates', 'admin/system_currency/'],
    ['newsletter template new', 'newsletter/template/new/'],
    ['widget new', 'admin/widget_instance/new/'],
    ['cart price rule new', 'sales_rule/promo_quote/new/'],
    ['catalog rule new', 'catalog_rule/promo_catalog/new/'],
    ['email template new', 'admin/email_template/new/'],
    ['user new', 'admin/user/new/'],
    ['role new', 'admin/user_role/editrole/'],
    ['store config design', 'theme/design_config/'],
    ['import', 'admin/import/'],
    ['export', 'admin/export/'],
    ['reviews', 'review/product/index/'],
    ['url rewrite new', 'admin/url_rewrite/edit/'],
    ['sitemap new', 'admin/sitemap/new/'],
    ['integrations', 'admin/integration/'],
    ['cache management', 'admin/cache/'],
    ['index management', 'indexer/indexer/list/'],
];

/**
 * Vendor routes a Nebula screen replaced without overriding, or after overriding.
 *
 * `GridReachableOnVendorRouteTest` proves a grid is *reachable* on a vendor route. It cannot
 * prove the vendor route stopped rendering the old grid, because that markup is core's and this
 * repository never sees it. These are the routes where the two can disagree, so they are loaded
 * and looked at.
 *
 * The list is short on purpose: fifty-six of fifty-seven conversions overrode the vendor handle
 * in place and were never at risk. These two are the ones that were, and both are fixed — they
 * stay here so they stay fixed.
 */
export const SUPERSEDED_VENDOR_SCREENS: [string, string][] = [
    // Fixed by #113. Here so it stays fixed.
    ['notifications (vendor route)', 'admin/notification/index/'],
    // Fixed by #116, which also had to remove the vendor container outright: blanking it leaves
    // its page-toolbar buttons behind, and one of them linked into core's legacy Add form.
    ['custom variables (vendor route)', 'admin/system_variable/index/'],
];
