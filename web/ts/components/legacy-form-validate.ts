/**
 * Submit-time validation for server-rendered CORE forms.
 *
 * The sales document screens (New Invoice, New Credit Memo, New Shipment) render Magento's own
 * `Widget\Form\Container` markup, which we do not own and are not rebuilding yet. Each one ended
 * with an inline `require(['jquery', 'mage/mage'], ...)` binding
 * `$('#edit_form').mage('form').mage('validation')`, and those three `require` calls are three of
 * the reasons those pages still boot RequireJS at all.
 *
 * This replaces all of them with one delegated listener. A template opts in with
 * `data-nebula-legacy-validate` and needs no script of its own, which is the point: the previous
 * arrangement put a slightly different copy of the same binding in each template, and the credit
 * memo copy had grown a behaviour the other two silently lacked.
 *
 * The attribute may sit on the form OR on any ancestor, and on these pages it has to be an
 * ancestor: the `<form>` is emitted by core's `Widget\Form\Container::getFormHtml()`, and
 * `Framework\Data\Form` renders a fixed attribute list (id, action, method, enctype, class,
 * onsubmit, target). There is no supported way to put a data attribute on it from a template, so
 * the template wraps it in a marked div instead.
 *
 * THE BEHAVIOUR WORTH KEEPING. The credit memo passed a `highlight` callback that opened the
 * `<details>` containing an invalid field. Without it, validation fails, focus moves to a field
 * inside a collapsed section, and the user sees a form that refuses to submit and will not say
 * why. `validate.ts` scrolls to the first error on its own, but it does that while the field is
 * still hidden, so the reveal has to happen after and the scroll has to be redone.
 *
 * THE BEHAVIOUR DELIBERATELY DROPPED. The same call passed
 * `validationUrl: '{$block->getValidationUrl()}'`. Neither `Widget\Form\Container` nor
 * `Order\Creditmemo\Create` defines `getValidationUrl`, so the magic getter returned null and the
 * attribute rendered empty: the remote check has never run on this page. Verified 2026-08-21.
 * Nothing is lost, and saying so here is cheaper than someone rediscovering it.
 *
 * FAILS OPEN, AND SAYS SO. If `window.Nebula.validateForm` is missing the submit is allowed
 * through. That is deliberate and stays deliberate: a validator that cannot load must not become a
 * form that cannot be submitted, and the server validates these documents regardless.
 *
 * What was not deliberate is the silence. Failing open quietly means a broken bundle looks exactly
 * like a working one from this seam — every form still submits, every screen still looks right,
 * and the only difference is that invalid input now reaches the controller and comes back as a
 * server error the user has to interpret. That is the shape of every defect this whole plan came
 * out of, sitting inside the code written to defend against them. So it warns, once per form,
 * developer mode only.
 */

import { announceFailOpen } from '../util/fail-open';

const SELECTOR = '[data-nebula-legacy-validate]';
const ERROR_CLASS = 'nebula-field-error';

/**
 * Open every `<details>` holding a failed field, then put the user on the first one.
 *
 * The scroll and focus repeat what validateForm already did, on purpose: it ran while the field
 * was inside a closed `<details>`, where scrollIntoView has nothing to scroll to and focus() does
 * not take.
 */
function revealErrors(form: HTMLFormElement): void {
    const failed = form.querySelectorAll<HTMLElement>(`.${ERROR_CLASS}`);
    if (failed.length === 0) return;

    failed.forEach((field) => {
        let details = field.closest('details');
        while (details) {
            details.open = true;
            details = details.parentElement?.closest('details') ?? null;
        }
    });

    const first = failed[0];
    if (!first) return;

    first.scrollIntoView({ behavior: 'smooth', block: 'center' });
    first.focus();
}

function onSubmit(event: Event): void {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.closest(SELECTOR)) return;

    const validate = window.Nebula?.validateForm;
    if (typeof validate !== 'function') {
        announceFailOpen(form, 'legacy-form-validate');
        return;
    }

    if (validate(form)) return;

    event.preventDefault();
    revealErrors(form);
}

/**
 * Delegated rather than bound per form, so a container rendered by a later AJAX round trip is
 * covered without anything having to re-run.
 */
export function installLegacyFormValidate(): void {
    document.addEventListener('submit', onSubmit, true);
}

export const __testables = { onSubmit, revealErrors };
