/**
 * Admin PRG POST helpers.
 *
 * The order-create Nebula bridges post from inside the nested #edit_form, so they
 * build a throwaway <form> appended to <body> and submit it. Every such POST MUST
 * carry the admin `form_key`: Magento's Backend\App\AbstractAction::_processUrlKeys()
 * validates form_key on every POST and, on failure, sets FLAG_NO_DISPATCH and
 * redirects to the startup page (the dashboard) BEFORE the controller runs — which
 * looks like "the button just sends me to the dashboard and nothing happens".
 * Centralised here so the form_key is never forgotten by an individual bridge.
 */

/**
 * Where to put the user back after a full page round trip.
 *
 * The order-create mutations now update in place (util/order-create-ajax.ts), so
 * this no longer fires on the happy path. It still matters for the fallbacks: a
 * failed or blocked fetch hands over to a real POST, and any page that still uses
 * postAdminForm directly gets the same courtesy. Without it the browser lands at
 * the top and the user loses their place.
 *
 * sessionStorage (not history state) because the round trip is a POST followed by
 * a redirect to a different URL, so there is no history entry to hang state off.
 */
const RESTORE_KEY = 'nebula:order-create:restore';

interface RestorePoint {
    y: number;
}

/**
 * Remember the current scroll offset before a PRG.
 *
 * Offset only, deliberately. The first version also stored the id of the nearest
 * panel and scrolled that back into view, which sounds better but was worse: the
 * lookup walked up with `closest('[id], …')`, that matched `<body id="html-body">`
 * whenever the click came from a programmatic or unfocused element, and scrolling
 * the body into view puts you at the very top — the exact problem this is meant to
 * solve. A raw offset cannot mis-target. Content above the action can grow (adding
 * a product adds a cart row), so the landing point drifts by a row at most.
 */
function rememberPosition(): void {
    try {
        const point: RestorePoint = { y: window.scrollY };
        sessionStorage.setItem(RESTORE_KEY, JSON.stringify(point));
    } catch {
        // Private mode or a full storage quota: losing the scroll position is not
        // worth failing the action over.
    }
}

/**
 * Restore the position saved by the PRG that led here. Called once on load;
 * consumes the entry so a later normal navigation is not hijacked.
 */
export function restoreOrderCreatePosition(): void {
    let point: RestorePoint | null = null;
    try {
        const raw = sessionStorage.getItem(RESTORE_KEY);
        sessionStorage.removeItem(RESTORE_KEY);
        if (raw) point = JSON.parse(raw) as RestorePoint;
    } catch {
        return;
    }
    const y = point?.y;
    if (typeof y !== 'number' || y <= 0) return;

    // Timing is the whole difficulty here. This runs from the bundle's top level,
    // so on the first attempt the body is often not parsed yet and the document is
    // barely a viewport tall; scrollTo() then clamps to 0 and the restore silently
    // does nothing. Alpine's x-cloak/x-show reveal adds a second round of growth
    // after that. So wait for load, then retry for a few frames until the offset
    // actually takes or the page turns out to be genuinely too short to reach it.
    const MAX_ATTEMPTS = 20;
    let attempts = 0;

    const apply = (): void => {
        window.scrollTo({ top: y });
        attempts += 1;

        // Retry until the offset actually takes. Do NOT try to detect "the page is
        // too short to reach y" and bail early: while the document is still growing
        // its max scroll is ~0, so any such check is true on the first frame and
        // kills the retry that was the entire point. Overshooting a genuinely short
        // page is harmless, the browser clamps it.
        if (Math.abs(window.scrollY - y) >= 4 && attempts < MAX_ATTEMPTS) {
            requestAnimationFrame(apply);
        }
    };

    const start = (): void => {
        requestAnimationFrame(apply);
        // One late attempt as well: Alpine's x-cloak reveal can add height after the
        // frame budget above has run out on a slow page.
        window.setTimeout(apply, 300);
    };

    if (document.readyState === 'complete') {
        start();
    } else {
        window.addEventListener('load', start, { once: true });
    }
}

/** The admin CSRF form key from the page (global FORM_KEY, else the hidden input). */
export function readFormKey(): string {
    const w = window as unknown as { FORM_KEY?: string };
    if (typeof w.FORM_KEY === 'string' && w.FORM_KEY !== '') {
        return w.FORM_KEY;
    }
    const el = document.querySelector<HTMLInputElement>('input[name="form_key"]');
    return el?.value ?? '';
}

function buildForm(url: string): HTMLFormElement {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = url;
    form.style.display = 'none';
    const fk = document.createElement('input');
    fk.type = 'hidden';
    fk.name = 'form_key';
    fk.value = readFormKey();
    form.appendChild(fk);
    return form;
}

function appendField(form: HTMLFormElement, name: string, value: string): void {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = name;
    input.value = value;
    form.appendChild(input);
}

/** Build a form (with form_key) from a plain field map and submit it. */
export function postAdminForm(url: string, fields: Record<string, string | number>): void {
    if (!url) return;
    rememberPosition();
    const form = buildForm(url);
    Object.keys(fields).forEach((name) => appendField(form, name, String(fields[name] ?? '')));
    document.body.appendChild(form);
    form.submit();
}

/**
 * Field names the native order-create panels own, and which therefore exist only
 * in the DOM until something posts them. Prefix match on the FormData keys.
 */
const ORDER_DATA_PREFIXES = ['order[account]', 'order[billing_address]', 'order[shipping_address]'];

/** Top-level flags that travel with the address panels. */
const ORDER_DATA_EXACT = ['shipping_as_billing'];

/**
 * Read the create-order form's current Account/Billing/Shipping values.
 *
 * FormData already does the right thing for us: it skips disabled controls (so
 * the same-as-billing fieldset and the inactive half of the region pair are
 * excluded, exactly as on a real submit) and skips nameless ones (so the
 * add-address dialog contributes nothing).
 *
 * Shipping and payment method are deliberately NOT included. Those are owned by
 * their own PRG controllers and are already persisted on the quote, so resending
 * them would let a stale DOM value overwrite a newer choice.
 */
export function readOrderFormData(): Record<string, string> {
    const form = document.getElementById('edit_form');
    if (!(form instanceof HTMLFormElement)) return {};

    const fields: Record<string, string> = {};
    new FormData(form).forEach((value, key) => {
        if (typeof value !== 'string') return;
        const wanted =
            ORDER_DATA_EXACT.includes(key) || ORDER_DATA_PREFIXES.some((p) => key.startsWith(p));
        if (wanted) fields[key] = value;
    });
    return fields;
}

/**
 * Post an order-create PRG, carrying the panels' current values along with it.
 *
 * Every button on the create-order page other than Submit posts a small payload
 * and then re-renders from the quote. Because the native panels hold their values
 * client-side, a bare post meant the re-render came back with the address fields
 * empty and the user lost what they had typed; rate collection failed for the
 * mirror-image reason. Sending the form data too, and having the controllers
 * import it (PostedQuoteData), keeps the quote in step with the screen.
 *
 * The caller's own fields win, so an explicit item_id/qty/method is never
 * shadowed by something scraped out of the form.
 */
export function postOrderCreateForm(url: string, fields: Record<string, string | number>): void {
    postAdminForm(url, { ...readOrderFormData(), ...fields });
}

/**
 * Build a form (with form_key) by cloning existing inputs by name/value, and
 * submit it. Used by the product picker, whose payload is a set of item[i][...]
 * inputs rather than a plain map.
 *
 * This is an order-create PRG too, so it carries the panels' current values for
 * the same reason postOrderCreateForm does: Add to Order used to come back with
 * the address fields wiped. The cloned inputs are appended last so the picker's
 * own payload always wins.
 */
export function postAdminInputs(url: string, inputs: ArrayLike<HTMLInputElement>): void {
    if (!url) return;
    rememberPosition();
    const form = buildForm(url);
    const carried = readOrderFormData();
    Object.entries(carried).forEach(([name, value]) => appendField(form, name, value));
    Array.from(inputs).forEach((input) => appendField(form, input.name, input.value));
    document.body.appendChild(form);
    form.submit();
}

/**
 * Expose a state-changing POST as `window.Nebula.postAction(url)`.
 *
 * Some admin actions are POST-only controllers (they implement
 * HttpPostActionInterface), so an <a href> to them is not merely bad CSRF practice —
 * Magento's front controller answers a GET with a 404. Nebula's order view shipped
 * exactly that for Cancel: the button 404'd rather than cancelling anything.
 *
 * Templates that need one of these actions call this instead of linking, so the
 * request carries the form_key and the right verb. Pair it with
 * window.Nebula.confirm() when the action is destructive.
 */
export function registerPostAction(): void {
    window.Nebula = Object.assign({}, window.Nebula ?? {}, {
        postAction(url: string): void {
            postAdminForm(url, {});
        },
    });
}
