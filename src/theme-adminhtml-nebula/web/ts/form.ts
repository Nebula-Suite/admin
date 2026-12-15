/**
 * Nebula Form — the `nebulaForm` Alpine component used by both Simple and
 * EAV form shells. Owns save orchestration:
 *   1. Run the single validator (`Nebula.validateForm`) on the DOM inputs.
 *   2. Let every registered Alpine model validate itself too (optional hook).
 *   3. Serialize all models into hidden inputs via `nebulaModels.serializeAll`.
 *   4. Submit the form via requestSubmit().
 *
 * No validation rules live in this file — they all live in validate.ts.
 */

import { t } from './i18n';
import { announceFailOpen } from './util/fail-open';
import { revealAncestorPanels } from './modal';
import type { NebulaModelStore } from './models';

interface FormState {
    saving: boolean;
    saveAndContinue: boolean;
    saveWithBack(form: HTMLFormElement | null, back: string | boolean): void;
    saveWithNext(form: HTMLFormElement | null, nextId: string): void;
    submitTo(
        form: HTMLFormElement | null,
        url: string,
        confirm?: string,
        confirmTitle?: string,
        danger?: boolean,
        confirmText?: string
    ): Promise<void>;
    submitToModal(form: HTMLFormElement | null, url: string, title?: string): void;
    postTo(
        url: string,
        fields: Record<string, string>,
        confirm?: string,
        confirmTitle?: string,
        danger?: boolean,
        confirmText?: string
    ): Promise<void>;
}

/**
 * Serialize every registered Alpine model into the form's hidden inputs. This is
 * the single step that carries model-backed fields (WYSIWYG, repeaters, EAV
 * widgets, ...) into the POST body; if it is skipped, those edits are silently
 * lost on submit.
 */
export function serializeModels(form: HTMLFormElement): void {
    const models = window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
    if (models && typeof models.serializeAll === 'function') {
        models.serializeAll(form);
    }
}

/**
 * Shared save preamble: run the DOM validator + every registered model's
 * validator, flip the loading state, and serialize models into hidden inputs.
 * Returns the form when it is safe to submit, or null when validation blocked it.
 */
function prepareSubmit(state: FormState, form: HTMLFormElement | null): HTMLFormElement | null {
    if (!form) {
        // eslint-disable-next-line no-console
        console.error('Nebula: form element not found');
        return null;
    }

    // The second fail-open seam, and the bigger one: this runs for every Nebula-owned form in the
    // admin, not just the three core sales documents `legacy-form-validate.ts` covers. Same
    // deliberate behaviour, same reason it now says so. See `util/fail-open.ts`.
    if (window.Nebula && typeof window.Nebula.validateForm === 'function') {
        if (!window.Nebula.validateForm(form)) {
            state.saving = false;
            state.saveAndContinue = false;
            return null;
        }
    } else {
        announceFailOpen(form, 'nebulaForm');
    }

    const models = window.Alpine.store('nebulaModels') as NebulaModelStore | undefined;
    if (models && typeof models.validateAll === 'function' && !models.validateAll()) {
        state.saving = false;
        state.saveAndContinue = false;
        return null;
    }

    state.saving = true;

    if (window.Nebula?.showSaveLoader) {
        window.Nebula.showSaveLoader();
    }

    serializeModels(form);

    return form;
}

/** Set or replace a hidden input's value on the form. */
function setHiddenInput(form: HTMLFormElement, name: string, value: string): void {
    let input = form.querySelector<HTMLInputElement>(`input[name="${name}"]`);
    if (!input) {
        input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        form.appendChild(input);
    }
    input.value = value;
}

export function createForm(): FormState {
    return {
        saving: false,
        saveAndContinue: false,

        saveWithBack(this: FormState, form: HTMLFormElement | null, back: string | boolean): void {
            const ready = prepareSubmit(this, form);
            if (!ready) {
                return;
            }

            this.saveAndContinue = Boolean(back);

            // Reconcile the back hidden input with the requested mode.
            //   - non-empty string  → set (e.g. 'continue', 'duplicate')
            //   - true              → set to '1' (boolean-style controllers)
            //   - false / '' / null → REMOVE the input entirely so
            //     controllers that do `$data['back'] ?? 'close'` (CMS Block/Page)
            //     fall through to their default instead of seeing an empty
            //     string that matches none of {continue, close, duplicate}.
            const existing = ready.querySelector<HTMLInputElement>('input[name="back"]');
            const shouldSend = typeof back === 'string' ? back !== '' : Boolean(back);
            if (shouldSend) {
                const backInput = existing ?? Object.assign(document.createElement('input'), {
                    type: 'hidden',
                    name: 'back',
                });
                backInput.value = typeof back === 'string' ? back : '1';
                if (!existing) ready.appendChild(backInput);
            } else if (existing) {
                existing.remove();
            }

            ready.requestSubmit();
        },

        // Save-and-next/previous for the generic record pager: validate + save
        // this form, carrying `next_item` so the stock save controller redirects
        // to the neighbouring record's edit page.
        saveWithNext(this: FormState, form: HTMLFormElement | null, nextId: string): void {
            const ready = prepareSubmit(this, form);
            if (!ready) {
                return;
            }

            setHiddenInput(ready, 'next_item', nextId);
            ready.requestSubmit();
        },

        // Retarget the edit form at another controller and post it, for the
        // definition-declared buttons whose action needs the form's own fields
        // rather than just a record id. Core's Delete User is the reason this
        // exists: it verifies `current_password` out of the form it was posted
        // from, so a synthetic POST carrying only the id is rejected.
        //
        // Deliberately skips prepareSubmit's validation. These actions destroy
        // or side-step the record rather than saving it, so refusing to run
        // because an unrelated field is empty would be wrong. Serialization
        // still happens, via the capture-phase submit listener below.
        async submitTo(
            this: FormState,
            form: HTMLFormElement | null,
            url: string,
            confirm?: string,
            confirmTitle?: string,
            danger = true,
            confirmText = ''
        ): Promise<void> {
            if (!form || !url) {
                return;
            }

            if (confirm && window.Nebula?.confirm) {
                const ok = await window.Nebula.confirm({
                    title: confirmTitle || confirm,
                    message: confirmTitle ? confirm : '',
                    danger,
                    ...(confirmText ? { confirmText } : {}),
                });
                if (!ok) {
                    return;
                }
            }

            form.action = url;
            form.requestSubmit();
        },

        /*
         * The same submit, landing in a dialog instead of the window.
         *
         * For a preview, leaving the page is the wrong answer: you navigate away
         * to look at the rendered thing and come back to find the edit gone.
         * Core's newsletter preview does exactly that. So the form is retargeted
         * at an iframe inside a <dialog> and posted there, and the page it was
         * posted from never moves.
         *
         * `target` and `action` are put back afterwards, because the form is the
         * real edit form and its own Save must still go where it always did.
         */
        submitToModal(this: FormState, form: HTMLFormElement | null, url: string, title?: string): void {
            const dialog = document.getElementById('nebula-form-preview') as HTMLDialogElement | null;
            const frame = document.getElementById('nebula-form-preview-frame') as HTMLIFrameElement | null;

            if (!form || !url || !dialog || !frame) {
                return;
            }

            const heading = document.getElementById('nebula-form-preview-title');
            if (heading && title) {
                heading.textContent = title;
            }

            const previousAction = form.getAttribute('action') ?? '';
            const previousTarget = form.getAttribute('target') ?? '';

            // The model-backed fields (WYSIWYG above all) only reach the POST
            // body once serialized, and a preview of a newsletter with an empty
            // body would be a convincing-looking lie.
            serializeModels(form);

            form.setAttribute('action', url);
            form.setAttribute('target', 'nebula-form-preview-frame');
            form.submit();

            if (previousAction) {
                form.setAttribute('action', previousAction);
            } else {
                form.removeAttribute('action');
            }
            if (previousTarget) {
                form.setAttribute('target', previousTarget);
            } else {
                form.removeAttribute('target');
            }

            revealAncestorPanels(dialog);
            dialog.showModal();
        },

        // Post a synthetic form to a controller that acts on a record id alone,
        // leaving the edit form untouched. The counterpart to submitTo: this is
        // for the buttons whose action does not care what is on screen (revoke
        // this user's tokens, delete this store view).
        async postTo(
            this: FormState,
            url: string,
            fields: Record<string, string>,
            confirm?: string,
            confirmTitle?: string,
            danger = false,
            confirmText = ''
        ): Promise<void> {
            if (!url) {
                return;
            }

            if (confirm && window.Nebula?.confirm) {
                const ok = await window.Nebula.confirm({
                    title: confirmTitle || confirm,
                    message: confirmTitle ? confirm : '',
                    danger,
                    ...(confirmText ? { confirmText } : {}),
                });
                if (!ok) {
                    return;
                }
            }

            const form = document.createElement('form');
            form.method = 'POST';
            form.action = url;
            for (const [name, value] of Object.entries(fields)) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            }
            document.body.appendChild(form);
            form.submit();
        },
    };
}

/**
 * Serialize a Nebula form on its own submit event. The Save buttons serialize via
 * saveWith*, but a plain submit — Enter in a text field, or a script calling
 * requestSubmit() — would otherwise bypass serialization and silently drop every
 * model's edits. Runs in the capture phase so the hidden inputs are populated
 * before any other submit listener or the native submit.
 */
export function handleNebulaFormSubmit(event: Event): void {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }
    if (!form.matches('[x-ref="nebulaForm"], [x-ref="nebulaEavForm"]')) {
        return;
    }
    serializeModels(form);
}

/**
 * Register the `nebulaForm` Alpine component + the Ctrl/Cmd-S save shortcut
 * and the full-page save loader on `window.Nebula`.
 */
export function registerForm(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaForm', () => createForm());
    });

    // Serialize models on EVERY submit (Enter key or a programmatic
    // requestSubmit), not only the Save button's handler, so model-backed edits
    // are never silently dropped. Capture phase so it runs before other submit
    // listeners and the native submit.
    document.addEventListener('submit', handleNebulaFormSubmit, true);

    // Ctrl/Cmd+S save shortcut.
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
            e.preventDefault();
            const form = document.querySelector<HTMLElement>(
                '[x-ref="nebulaEavForm"], [x-ref="nebulaForm"]',
            );
            if (form) {
                const wrapper = form.closest<HTMLElement>('[x-data]');
                const saveBtn = wrapper?.querySelector<HTMLButtonElement>(
                    'button[data-nebula-save-action="saveWithBack"]',
                );
                if (saveBtn) saveBtn.click();
            }
        }
    });

    installSaveLoader();
}

function installSaveLoader(): void {
    const g = window as Window & { __nebulaSaveLoaderInstalled?: boolean };
    if (g.__nebulaSaveLoaderInstalled) return;
    g.__nebulaSaveLoaderInstalled = true;

    let overlay: HTMLElement | null = null;

    window.Nebula = Object.assign({}, window.Nebula ?? {}, {
        showSaveLoader(): void {
            if (overlay) return;

            overlay = document.createElement('div');
            overlay.id = 'nebula-save-overlay';
            overlay.innerHTML =
                '<div class="nebula-save-overlay">' +
                '<div class="nebula-save-overlay__box">' +
                '<svg class="nebula-save-overlay__spinner" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">' +
                '<circle class="nebula-save-overlay__track" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>' +
                '<path class="nebula-save-overlay__arc" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>' +
                '</svg>' +
                '<p class="nebula-save-overlay__label">' +
                t('Saving…') +
                '</p>' +
                '</div>' +
                '</div>';
            document.body.appendChild(overlay);
        },
        hideSaveLoader(): void {
            if (overlay) {
                overlay.remove();
                overlay = null;
            }
        },
    });

    window.addEventListener('pageshow', () => window.Nebula?.hideSaveLoader?.());

    // The shell carries `novalidate`, so this is the safety net for a custom shell that does not:
    // when the browser's constraint validation refuses a requestSubmit(), no submit event fires
    // and nothing else would take the overlay down. `invalid` does not bubble — capture it.
    document.addEventListener(
        'invalid',
        (event) => {
            const target = event.target;
            if (target instanceof Element && target.closest('form[data-nebula-form], form[x-ref="nebulaForm"], form[x-ref="nebulaEavForm"]')) {
                window.Nebula?.hideSaveLoader?.();
            }
        },
        true,
    );
}
