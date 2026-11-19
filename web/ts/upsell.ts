/**
 * Nebula Pro Upsell Dialog.
 *
 * A reusable "this is a Nebula Pro feature" modal. No server markup: the <dialog>
 * is built when a prompt opens it and removed again on close, so no admin page
 * (login and 2FA included) carries a hidden upgrade dialog. State lives in the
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

const DIALOG_ID = 'nebula-upsell-dialog';

const STAR_PATH = 'M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z';

/**
 * Build the dialog for the given options. Copy goes in through textContent and
 * the CTA href is only set for http(s) URLs, so no caller string becomes markup.
 *
 * @param options Resolved title, message, badge and CTA.
 * @returns A detached, closed <dialog>.
 */
function buildDialog(options: ResolvedUpsellOptions): HTMLDialogElement {
    const dlg = document.createElement('dialog');
    dlg.id = DIALOG_ID;
    dlg.setAttribute('aria-labelledby', 'nebula-upsell-title');
    dlg.className = 'nebula-modal nebula-upsell';
    dlg.innerHTML = `
        <div class="nebula-upsell-body">
            <div class="nebula-upsell-row">
                <div class="nebula-upsell-icon">
                    <svg width="20" height="20" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="${STAR_PATH}"/></svg>
                </div>
                <div class="nebula-upsell-copy">
                    <div class="nebula-upsell-heading">
                        <h2 id="nebula-upsell-title" class="nebula-upsell-title" data-nebula-upsell-title></h2>
                        <span class="nebula-upsell-badge" data-nebula-upsell-badge></span>
                    </div>
                    <p class="nebula-upsell-text" data-nebula-upsell-message></p>
                </div>
            </div>
        </div>
        <div class="nebula-upsell-footer">
            <button type="button" data-nebula-upsell-dismiss class="nebula-btn nebula-btn-ghost">Not now</button>
            <a data-nebula-upsell-cta target="_blank" rel="noopener" class="nebula-btn nebula-btn-primary"></a>
        </div>`;

    const set = (selector: string, text: string): void => {
        const el = dlg.querySelector<HTMLElement>(selector);
        if (el) {
            el.textContent = text;
        }
    };
    set('[data-nebula-upsell-title]', options.title);
    set('[data-nebula-upsell-badge]', options.badge);
    set('[data-nebula-upsell-message]', options.message);
    set('[data-nebula-upsell-cta]', options.ctaLabel);
    const cta = dlg.querySelector<HTMLAnchorElement>('[data-nebula-upsell-cta]');
    if (cta && /^https?:\/\//i.test(options.ctaUrl)) {
        cta.href = options.ctaUrl;
    }
    return dlg;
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
        return document.getElementById(DIALOG_ID) as HTMLDialogElement | null;
    }

    function closeStore(): void {
        const reactive = (window.Alpine?.store('nebulaUpsell') as UpsellStore | undefined) ?? store;
        if (reactive.open) {
            reactive.close();
        }
    }

    function onOpen(): void {
        if (!store.options) {
            return;
        }
        const dlg = getDialog() ?? buildDialog(store.options);
        if (!dlg.isConnected) {
            dlg.addEventListener('cancel', (event) => {
                event.preventDefault();
                closeStore();
            });
            dlg.addEventListener('click', (event) => {
                if (event.target === dlg) {
                    closeStore();
                }
            });
            dlg.querySelector('[data-nebula-upsell-dismiss]')?.addEventListener('click', closeStore);
            dlg.querySelector('[data-nebula-upsell-cta]')?.addEventListener('click', closeStore);
            document.body.appendChild(dlg);
        }
        if (!dlg.open) {
            dlg.showModal();
            // Chrome closes a modal on the SECOND Escape without a cancelable `cancel` event, and a
            // programmatic dlg.close() fires none: the dialog is gone, the store still says open,
            // the promise never settles, and the next show() is refused as concurrent (dead
            // buttons). `close` always fires, so reset the store there.
            dlg.addEventListener(
                'close',
                () => {
                    closeStore();
                    dlg.remove();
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
