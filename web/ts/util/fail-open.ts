/**
 * One place to say "the validator was not there, and the submit went through anyway".
 *
 * TWO SEAMS FAIL OPEN, not one. Phase 3.3 named `components/legacy-form-validate.ts`, which covers
 * the three core sales-document screens. `form.ts` does the same thing for the `nebulaForm` Alpine
 * component, which is every Nebula-owned form in the admin — the far bigger surface, and the one
 * that was not on the list. Both are deliberate and both stay deliberate: a validator that cannot
 * load must not become a form that cannot be submitted, and the server validates regardless.
 *
 * The silence was the part that was not deliberate. A bundle that failed to load looks exactly
 * like a working one from either seam: every form still submits, every screen still looks right,
 * and the only difference is that invalid input reaches the controller and comes back as a server
 * error somebody has to interpret. That is the shape of every defect this plan came out of, living
 * inside the code written to defend against them.
 *
 * Once per form, so a user submitting three times gets one line rather than three. A `WeakSet` and
 * not a counter, because a container rendered by a later AJAX round trip is a different form and
 * deserves its own warning, and holding the element here does not keep it alive once the page
 * drops it.
 *
 * Developer mode only, read from `window.Nebula.developerMode`, which `root.phtml` sets before the
 * bundle loads. A merchant cannot act on any of it.
 */

const announced = new WeakSet<HTMLFormElement>();

export function announceFailOpen(form: HTMLFormElement, where: string): void {
    if (!window.Nebula?.developerMode || announced.has(form)) return;
    announced.add(form);

    // eslint-disable-next-line no-console
    console.warn(
        `[Nebula] [fail-open] ${where}: window.Nebula.validateForm is missing, so this submit was `
        + 'NOT validated in the browser and was allowed through on purpose. Anything invalid on it '
        + 'reaches the controller instead of being caught here. Form: '
        + `${form.id ? `#${form.id}` : '(no id)'} -> ${form.getAttribute('action') || '(no action)'}`,
    );
}

/** Test-only: forget what has been announced, so cases do not leak into each other. */
export const __testables = { announced };
