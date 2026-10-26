/**
 * Nebula Pro Upsell Dialog.
 *
 * A reusable "this is a Nebula Pro feature" modal. Mounted once globally via
 * root.phtml (see components/upsell-dialog.phtml). State lives in the
 * Alpine.store('nebulaUpsell') instance returned by createUpsellStore().
 *
 *   window.Nebula.upsell({ title, message, ctaLabel, ctaUrl });
 *
 * The CTA is a link, so the dialog has no "result" — it just opens, and closes
 * on Esc / backdrop / dismiss (or when the user follows the upgrade link). The
 * copy + URL come from the caller (server-side Nebula\ProMarketing\Model\Upsell),
 * so this file is presentation only.
 */

import type { UpsellOptions } from './types';

interface ResolvedUpsellOptions {
    title: string;
    message: string;
    ctaLabel: string;
    ctaUrl: string;
    badge: string;
}

export interface UpsellStore {
    open: boolean;
    options: ResolvedUpsellOptions | null;
    show(options: UpsellOptions): void;
    close(): void;
}

function resolveOptions(options: UpsellOptions): ResolvedUpsellOptions {
    return {
        title: options.title,
        message: options.message,
        ctaLabel: options.ctaLabel ?? 'Upgrade to Nebula Pro',
        ctaUrl: options.ctaUrl,
        badge: options.badge ?? 'PRO',
    };
}

export function createUpsellStore(): UpsellStore {
    return {
        open: false,
        options: null,
        show(options: UpsellOptions): void {
            if (this.open) {
                return;
            }
            this.options = resolveOptions(options);
            this.open = true;
        },
        close(): void {
            this.open = false;
            this.options = null;
        },
    };
}

/**
 * Wire createUpsellStore() into Alpine + expose window.Nebula.upsell().
 * Called once from nebula-core.ts. Mirrors installConfirm(): the wrappers call
 * the base methods with .call(this) so mutations go through the Alpine-reactive
 * proxy (binding to the raw store bypasses reactivity and x-show never fires).
 */
export function installUpsell(): UpsellStore {
    const store = createUpsellStore();

    // Native <dialog> via showModal() — top layer, ::backdrop, Esc, inert
    // background and focus return are all native; no scrim / focus-trap here.
    function getDialog(): HTMLDialogElement | null {
        return document.getElementById('nebula-upsell-dialog') as HTMLDialogElement | null;
    }

    function onOpen(): void {
        const dlg = getDialog();
        if (!dlg) {
            return;
        }
        if (!dlg.open) {
            dlg.showModal();
            // The template wires `@cancel.prevent` for Escape. Chrome closes a modal on the SECOND
            // Escape without a cancelable `cancel` event, and a programmatic dlg.close() fires none:
            // the dialog is gone, the store still says open, the promise never settles, and the
            // next show() is refused as concurrent — dead buttons. `close` always fires; use it.
            dlg.addEventListener(
                'close',
                () => {
                    const reactive = (window.Alpine?.store('nebulaUpsell') as UpsellStore | undefined) ?? store;
                    if (reactive.open) {
                        reactive.close();
                    }
                },
                { once: true },
            );
        }
        const focusTarget = dlg.querySelector<HTMLElement>('[data-nebula-upsell-cta]')
            ?? dlg.querySelector<HTMLElement>('[data-nebula-upsell-dismiss]');
        queueMicrotask(() => focusTarget?.focus());
    }

    function onClose(): void {
        const dlg = getDialog();
        if (dlg?.open) {
            dlg.close();
        }
    }

    const baseShow = store.show;
    const baseClose = store.close;

    store.show = function (options) {
        const wasOpen = this.open;
        baseShow.call(this, options);
        if (!wasOpen && this.open) {
            onOpen();
        }
    };
    store.close = function () {
        const wasOpen = this.open;
        baseClose.call(this);
        if (wasOpen) {
            onClose();
        }
    };

    document.addEventListener('alpine:init', () => {
        window.Alpine.store('nebulaUpsell', store);
    });

    window.Nebula = Object.assign({}, window.Nebula ?? {}, {
        upsell(options: UpsellOptions): void {
            const reactive = (window.Alpine?.store('nebulaUpsell') as UpsellStore | undefined) ?? store;
            reactive.show(options);
        },
    });

    return store;
}
