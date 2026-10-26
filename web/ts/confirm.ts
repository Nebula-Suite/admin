/**
 * Nebula Confirm Dialog.
 *
 * Promise-based replacement for window.confirm(). Mounted once globally via
 * root.phtml (see components/confirm-dialog.phtml). State lives in the
 * Alpine.store('nebulaConfirm') instance returned by createConfirmStore().
 *
 *   await window.Nebula.confirm({ title, message, danger: true });
 *
 * Resolves true on confirm, false on cancel / Esc / backdrop / concurrent call.
 */

import type { ConfirmOptions } from './types';
import { revealAncestorPanels } from './modal';
import { t } from './i18n';

interface ResolvedOptions extends Required<Omit<ConfirmOptions, 'danger' | 'acknowledge'>> {
    danger: boolean;
    acknowledge: boolean;
}

export interface ConfirmStore {
    open: boolean;
    options: ResolvedOptions | null;
    show(options: ConfirmOptions): Promise<boolean>;
    confirm(): void;
    cancel(): void;
}

function resolveOptions(options: ConfirmOptions): ResolvedOptions {
    const danger = options.danger === true;
    const acknowledge = options.acknowledge === true;
    return {
        title: options.title,
        message: options.message,
        // An acknowledgement has nothing to confirm, so "OK" rather than "Confirm".
        confirmText: options.confirmText ?? (acknowledge ? t('OK') : (danger ? t('Delete') : t('Confirm'))),
        cancelText: options.cancelText ?? t('Cancel'),
        danger,
        acknowledge,
    };
}

export function createConfirmStore(): ConfirmStore {
    let resolver: ((value: boolean) => void) | null = null;

    const store: ConfirmStore = {
        open: false,
        options: null,
        show(options: ConfirmOptions): Promise<boolean> {
            if (this.open) {
                return Promise.resolve(false);
            }
            this.options = resolveOptions(options);
            this.open = true;
            return new Promise<boolean>((resolve) => {
                resolver = resolve;
            });
        },
        confirm(): void {
            this.open = false;
            this.options = null;
            const r = resolver;
            resolver = null;
            r?.(true);
        },
        cancel(): void {
            this.open = false;
            this.options = null;
            const r = resolver;
            resolver = null;
            r?.(false);
        },
    };

    return store;
}

/**
 * Wire createConfirmStore() into Alpine + expose window.Nebula.confirm().
 *
 * Called once from nebula-core.ts. The store is registered inside the
 * `alpine:init` handler so the dialog template (x-data="$store.nebulaConfirm")
 * can bind to it.
 */
export function installConfirm(): ConfirmStore {
    const store = createConfirmStore();

    // Native <dialog>: showModal() gives the top layer, ::backdrop scrim,
    // Esc-to-close, an inert background and automatic focus return on close —
    // so no scrim div, z-index, focus-trap or previous-focus bookkeeping here.
    function getDialog(): HTMLDialogElement | null {
        return document.getElementById('nebula-confirm-dialog') as HTMLDialogElement | null;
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
                    const reactive = (window.Alpine?.store('nebulaConfirm') as ConfirmStore | undefined) ?? store;
                    if (reactive.open) {
                        reactive.cancel();
                    }
                },
                { once: true },
            );
        }
        // Default focus to the safe action (Cancel for destructive prompts).
        const focusTarget = store.options?.danger
            ? dlg.querySelector<HTMLElement>('[data-nebula-confirm-cancel]')
            : dlg.querySelector<HTMLElement>('[data-nebula-confirm-confirm]');
        queueMicrotask(() => focusTarget?.focus());
    }

    function onClose(): void {
        const dlg = getDialog();
        if (dlg?.open) {
            dlg.close();
        }
    }

    // Keep raw method references (unbound). Wrappers call them with .call(this)
    // so when the wrapper is invoked via the Alpine-reactive proxy, `this` is
    // the proxy → all mutations propagate through reactivity. Binding to the
    // raw `store` here would lock `this` to the original object and silently
    // bypass Alpine's effect system — symptom: store.open updates but x-show
    // never re-fires.
    const baseShow = store.show;
    const baseConfirm = store.confirm;
    const baseCancel = store.cancel;

    store.show = function (options) {
        const wasOpen = this.open;
        const p = baseShow.call(this, options);
        if (!wasOpen && this.open) {
            onOpen();
        }
        return p;
    };
    store.confirm = function () {
        const wasOpen = this.open;
        baseConfirm.call(this);
        if (wasOpen) {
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
        window.Alpine.store('nebulaConfirm', store);
    });

    window.Nebula = Object.assign({}, window.Nebula ?? {}, {
        confirm(options: ConfirmOptions): Promise<boolean> {
            // Route through the reactive store proxy — calling show() on the
            // raw `store` reference mutates the underlying object directly
            // and bypasses Alpine's reactivity, so x-show never re-fires.
            // Fall back to the raw store only if Alpine hasn't booted yet
            // (window.Nebula.confirm is sometimes called from page scripts
            // that race with alpine:init).
            const reactive = (window.Alpine?.store('nebulaConfirm') as ConfirmStore | undefined) ?? store;
            return reactive.show(options);
        },
    });

    return store;
}
