/**
 * Nebula Prompt Dialog.
 *
 * Promise-based replacement for window.prompt(). Same shape and the same native
 * `<dialog>` as `confirm.ts` — mounted once from root.phtml, state in
 * `Alpine.store('nebulaPrompt')`.
 *
 *   const name = await window.Nebula.prompt({ title, label, value });
 *
 * Resolves the trimmed string, or `null` on cancel / Esc / backdrop / a concurrent
 * call. `null` and `''` are deliberately different answers: the caller can tell
 * "the user backed out" from "the user cleared the field", which `window.prompt`
 * also does and which the attribute-set editor relies on.
 *
 * WHY THIS EXISTS RATHER THAN A THIRD PARTY OR NOTHING (#90).
 *
 * Three call sites named a thing through `window.prompt`: an attribute group, a
 * saved view, a passkey. Native prompt is chrome-styled, ignores the admin's skin
 * and dark mode, puts the origin at the top, and — the reason it kept blocking work
 * — freezes the browser automation, so any screen that can reach one cannot be
 * driven end to end.
 *
 * VALIDATION IS THE POINT, not a bonus. Every one of the three has a rule that was
 * previously enforced *after* the value came back: the attribute-set editor checked
 * group-name uniqueness and then raised a second native `alert()` to say no. So the
 * admin typed a name, lost it, and got a second chrome dialog explaining why. A
 * `validate` hook keeps the dialog open with the message under the field, which is
 * one interaction instead of three.
 */

import type { PromptOptions } from './types';
import { revealAncestorPanels } from './modal';
import { t } from './i18n';

interface ResolvedPromptOptions {
    title: string;
    message: string;
    label: string;
    placeholder: string;
    confirmText: string;
    cancelText: string;
    inputType: 'text' | 'password';
    validate: ((value: string) => string | null) | null;
}

export interface PromptStore {
    open: boolean;
    value: string;
    error: string;
    options: ResolvedPromptOptions | null;
    show(options: PromptOptions): Promise<string | null>;
    submit(): void;
    cancel(): void;
}

/**
 * @param {PromptOptions} options What the caller passed.
 * @returns {ResolvedPromptOptions} The same with every optional filled in.
 */
function resolveOptions(options: PromptOptions): ResolvedPromptOptions {
    return {
        title: options.title,
        message: options.message ?? '',
        label: options.label ?? options.title,
        placeholder: options.placeholder ?? '',
        confirmText: options.confirmText ?? t('Save'),
        cancelText: options.cancelText ?? t('Cancel'),
        inputType: options.inputType ?? 'text',
        validate: options.validate ?? null,
    };
}

export function createPromptStore(): PromptStore {
    let resolver: ((value: string | null) => void) | null = null;

    const store: PromptStore = {
        open: false,
        value: '',
        error: '',
        options: null,

        show(options: PromptOptions): Promise<string | null> {
            if (this.open) {
                return Promise.resolve(null);
            }
            this.options = resolveOptions(options);
            this.value = options.value ?? '';
            this.error = '';
            this.open = true;

            return new Promise<string | null>((resolve) => {
                resolver = resolve;
            });
        },

        submit(): void {
            const value = this.value.trim();
            const complain = this.options?.validate?.(value) ?? null;
            if (complain) {
                // Stay open with the reason under the field. The whole reason this
                // dialog exists rather than a prompt plus an alert.
                this.error = complain;
                return;
            }
            this.open = false;
            this.options = null;
            this.error = '';
            const r = resolver;
            resolver = null;
            r?.(value);
        },

        cancel(): void {
            this.open = false;
            this.options = null;
            this.error = '';
            const r = resolver;
            resolver = null;
            // null, not '': "backed out" and "cleared the field" are different answers.
            r?.(null);
        },
    };

    return store;
}

/**
 * Wire createPromptStore() into Alpine and expose window.Nebula.prompt().
 *
 * The wrapper dance around show/submit/cancel is the same as `confirm.ts` and for
 * the same reason: the methods have to run against the Alpine reactive proxy, so
 * `this` is the proxy rather than the raw object, or the store mutates and nothing
 * re-renders. See the note there.
 */
export function installPrompt(): PromptStore {
    const store = createPromptStore();

    function getDialog(): HTMLDialogElement | null {
        return document.getElementById('nebula-prompt-dialog') as HTMLDialogElement | null;
    }

    function onOpen(): void {
        const dlg = getDialog();
        if (!dlg) {
            return;
        }
        if (!dlg.open) {
            revealAncestorPanels(dlg);
            dlg.showModal();
            // The template wires `@cancel.prevent` for Escape. Chrome closes a modal on the SECOND
            // Escape without a cancelable `cancel` event, and a programmatic dlg.close() fires none:
            // the dialog is gone, the store still says open, the promise never settles, and the
            // next show() is refused as concurrent — dead buttons. `close` always fires; use it.
            dlg.addEventListener(
                'close',
                () => {
                    const reactive = (window.Alpine?.store('nebulaPrompt') as PromptStore | undefined) ?? store;
                    if (reactive.open) {
                        reactive.cancel();
                    }
                },
                { once: true },
            );
        }
        // Focus the field and select what is in it, so a rename is one keystroke
        // away from being replaced — which is what a rename usually is.
        queueMicrotask(() => {
            const input = dlg.querySelector<HTMLInputElement>('[data-nebula-prompt-input]');
            input?.focus();
            input?.select();
        });
    }

    function onClose(): void {
        const dlg = getDialog();
        if (dlg?.open) {
            dlg.close();
        }
    }

    const baseShow = store.show;
    const baseSubmit = store.submit;
    const baseCancel = store.cancel;

    store.show = function (options) {
        const wasOpen = this.open;
        const p = baseShow.call(this, options);
        if (!wasOpen && this.open) {
            onOpen();
        }
        return p;
    };
    store.submit = function () {
        const wasOpen = this.open;
        baseSubmit.call(this);
        // Only closes when validation passed; a rejected submit leaves it open.
        if (wasOpen && !this.open) {
            onClose();
        }
    };
    store.cancel = function () {
        const wasOpen = this.open;
        baseCancel.call(this);
        if (wasOpen) {
            onClose();
        }
    };

    document.addEventListener('alpine:init', () => {
        window.Alpine.store('nebulaPrompt', store);
    });

    window.Nebula = Object.assign({}, window.Nebula ?? {}, {
        prompt(options: PromptOptions): Promise<string | null> {
            const reactive = (window.Alpine?.store('nebulaPrompt') as PromptStore | undefined) ?? store;
            return reactive.show(options);
        },
    });

    return store;
}
