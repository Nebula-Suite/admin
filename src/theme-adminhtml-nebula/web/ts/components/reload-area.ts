/**
 * The native replacement for core's `submitAndReloadArea(area, url)`.
 *
 * That function lives in `lib/web/mage/adminhtml/tools.js` and is pure Prototype:
 * `Form.serializeElements`, `$H`, `Ajax.Request`. Nebula ships none of it, so every
 * button whose only handler was that call has been dead — silently on the invoice
 * screen, where `widget/button.phtml` drops the onclick, and loudly on the credit
 * memo, where Nebula's own template wrote the call by hand and clicking it throws
 * `ReferenceError: submitAndReloadArea is not defined`. Three buttons across two
 * screens, all of them the merchant's only way to re-cost a document before
 * submitting it (#97).
 *
 * What core's version does, and what is reproduced here:
 *
 *   1. serialise every input/select/textarea inside the area
 *   2. append `isAjax=true` to the URL and POST the fields
 *   3. JSON response → `error` shows `message`; `ajaxExpired` + `ajaxRedirect` navigates
 *   4. anything else → replace the area's innerHTML with the response
 *
 * Three deliberate differences:
 *
 * - **`alert()` becomes a toast.** The error branch is a one-way message and #90
 *   is the standing decision to stop using native dialogs.
 * - **The form key is sent.** Core relied on it already being among the serialised
 *   fields; that is true on these two screens and is not a property to depend on,
 *   and a POST without it is bounced to the dashboard before the controller runs.
 * - **A failed request says so.** Core's `Ajax.Request` has no `onFailure` here, so
 *   a 500 or a dropped connection left the button looking like it had worked.
 *
 * Declarative rather than a `window.submitAndReloadArea` shim, because a global
 * would make the dead call sites look alive to `check_inert_buttons.py` while
 * telling nobody which pages actually rely on it. An attribute is greppable.
 */

import { t } from '../i18n';
import { readFormKey } from '../util/admin-post';

const AREA_ATTR = 'data-nebula-reload-area';
const URL_ATTR = 'data-nebula-reload-url';

interface AjaxEnvelope {
    error?: boolean;
    message?: string;
    ajaxExpired?: boolean | number;
    ajaxRedirect?: string;
}

/**
 * Every field core's version would have serialised: the area's own controls.
 *
 * `FormData` is not usable here — the controls are inside `#edit_form` but the
 * request must carry only this area's, which is the whole point of the "area"
 * argument. Disabled controls and unchecked boxes are skipped, matching both
 * `Form.serializeElements` and what a real form submit would send.
 *
 * @param {HTMLElement} area Container whose controls are being posted.
 * @returns {URLSearchParams} The serialised body.
 */
function serialiseArea(area: HTMLElement): URLSearchParams {
    const body = new URLSearchParams();
    const controls = area.querySelectorAll<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>(
        'input, select, textarea'
    );

    controls.forEach((el) => {
        if (!el.name || el.disabled) return;
        if (el instanceof HTMLInputElement && (el.type === 'checkbox' || el.type === 'radio') && !el.checked) {
            return;
        }
        if (el instanceof HTMLSelectElement && el.multiple) {
            Array.from(el.selectedOptions).forEach((opt) => body.append(el.name, opt.value));
            return;
        }
        body.append(el.name, el.value);
    });

    return body;
}

/**
 * @param {string} url The controller URL from the button.
 * @returns {string} The same URL with core's `isAjax=true` marker.
 */
function withAjaxFlag(url: string): string {
    return url + (url.includes('?') ? '&' : '?') + 'isAjax=true';
}

/**
 * Post an area's fields and replace it with what comes back.
 *
 * @param {HTMLElement} area Container to serialise and then replace.
 * @param {string} url Controller to post to.
 * @returns {Promise<void>} Resolves once the area has been updated or the error reported.
 */
export async function reloadArea(area: HTMLElement, url: string): Promise<void> {
    const body = serialiseArea(area);
    const formKey = readFormKey();
    if (formKey && !body.has('form_key')) {
        body.append('form_key', formKey);
    }

    area.setAttribute('aria-busy', 'true');

    let text: string;
    try {
        const response = await fetch(withAjaxFlag(url), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: body.toString(),
        });
        if (!response.ok) {
            // Core swallowed this case entirely, so a 500 read as success.
            window.nebulaToast?.('error', t('Could not update. The server returned %1.', response.status));
            return;
        }
        text = await response.text();
    } catch {
        window.nebulaToast?.('error', t('Could not update. The request did not complete.'));
        return;
    } finally {
        area.removeAttribute('aria-busy');
    }

    // Core probes with `responseText.isJSON()`, a Prototype extension. A body that
    // does not parse is the HTML branch, which is the normal one.
    let envelope: AjaxEnvelope | null = null;
    try {
        const parsed: unknown = JSON.parse(text);
        if (parsed && typeof parsed === 'object') {
            envelope = parsed as AjaxEnvelope;
        }
    } catch {
        envelope = null;
    }

    if (envelope) {
        if (envelope.ajaxExpired && envelope.ajaxRedirect) {
            window.location.href = envelope.ajaxRedirect;
            return;
        }
        if (envelope.error) {
            window.nebulaToast?.('error', envelope.message || t('Could not update.'));
            return;
        }
    }

    // Alpine's MutationObserver initialises any x-data in the replacement, so the
    // qty steppers in the new markup come back alive without a second pass.
    area.innerHTML = text;
}

/**
 * Delegated, so it covers markup that arrives in a replacement as well as the
 * markup present at load — which matters here, because the button being clicked
 * is usually inside the area it is about to replace.
 */
export function installReloadArea(): void {
    document.addEventListener('click', (event) => {
        const target = event.target as HTMLElement | null;
        const trigger = target?.closest<HTMLElement>(`[${AREA_ATTR}]`);
        if (!trigger) return;

        const areaId = trigger.getAttribute(AREA_ATTR) ?? '';
        const url = trigger.getAttribute(URL_ATTR) ?? '';
        const area = areaId ? document.getElementById(areaId) : null;
        if (!area || url === '') return;

        event.preventDefault();
        void reloadArea(area, url);
    });
}
