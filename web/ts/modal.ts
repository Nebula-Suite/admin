/**
 * Nebula Modal Mixin - Composable modal/wizard behavior for Alpine.js components.
 *
 * Usage: spread into any Alpine.data component to add modal capabilities.
 */

import type { ModalConfig, ModalSize, ModalState } from './types';

const sizeClasses: Record<ModalSize, string> = {
    sm: 'max-w-md',
    md: 'max-w-xl',
    lg: 'max-w-3xl',
    xl: 'max-w-5xl',
    full: 'max-w-7xl',
};

/**
 * Create modal mixin properties to spread into an Alpine.data component.
 *
 * The template must render the modal as a native `<dialog x-ref="nebulaModal">`.
 * openModal()/closeModal() drive it with showModal()/close(), so the browser
 * provides the top layer, the ::backdrop scrim, Esc-to-close, an inert
 * background, focus into the dialog and focus return on close — no JS scrim,
 * z-index, focus-trap or previous-focus bookkeeping. The template should wire
 * `@cancel.prevent="closeModal()"` (Esc) and `@click.self="closeModal()"`
 * (backdrop) so those routes flow through this state too.
 */
/**
 * Expand every collapsed ancestor `<details>` of a dialog before showing it.
 *
 * A `<dialog>` inside a collapsed `<details class="nebula-panel">` opens at
 * 0x0 and paints nothing, while `open` reports true and display computes
 * block — nothing errors, nothing is logged (#136). Every showModal() path
 * calls this first, so a dialog can always be opened programmatically (a
 * keyboard shortcut, a deep link, a grid action) regardless of which panel
 * it happens to live in.
 *
 * @param {Element} el The dialog about to be shown.
 * @returns {void}
 */
export function revealAncestorPanels(el: Element): void {
    let details = el.closest('details:not([open])');
    while (details) {
        (details as HTMLDetailsElement).open = true;
        details = details.parentElement?.closest('details:not([open])') ?? null;
    }
}

export function createModal(config: ModalConfig = {}): ModalState {
    const steps = config.steps ?? [];
    const size: ModalSize = config.size ?? 'lg';
    const onOpen = config.onOpen ?? null;
    const onClose = config.onClose ?? null;

    return {
        modalOpen: false,
        modalStep: 0,
        modalSteps: steps,
        modalSize: size,
        modalTitle: config.title ?? '',

        openModal(this: ModalState): void {
            this.modalStep = 0;
            this.modalOpen = true;

            if (onOpen) {
                onOpen.call(this);
            }

            const self = this;
            this.$nextTick?.(() => {
                const dialog = self.$refs?.nebulaModal as HTMLDialogElement | undefined;
                if (dialog && !dialog.open) {
                    revealAncestorPanels(dialog);
                    dialog.showModal();
                    // Escape is wired through `@cancel.prevent` in the templates, but Chrome closes
                    // a modal on the second Escape with no cancelable `cancel` event at all — the
                    // dialog is gone while modalOpen still says true. `close` always fires.
                    dialog.addEventListener(
                        'close',
                        () => {
                            if (self.modalOpen) {
                                self.closeModal();
                            }
                        },
                        { once: true },
                    );
                }
                if (self.$el) {
                    self.$el.dispatchEvent(new CustomEvent('nebula-modal:open', { bubbles: true }));
                }
                // showModal() already moves focus into the dialog; nudge it to the
                // first real field for a better starting point.
                const focusTarget = dialog?.querySelector<HTMLElement>(
                    'input, select, textarea, [tabindex]:not([tabindex^="-"])',
                );
                if (focusTarget) focusTarget.focus();
            });
        },

        closeModal(this: ModalState): void {
            const dialog = this.$refs?.nebulaModal as HTMLDialogElement | undefined;
            if (dialog?.open) {
                dialog.close();
            }
            this.modalOpen = false;

            if (onClose) {
                onClose.call(this);
            }

            if (this.$el) {
                this.$el.dispatchEvent(new CustomEvent('nebula-modal:close', { bubbles: true }));
            }
            // Native <dialog> returns focus to the element that opened it.
        },

        nextModalStep(this: ModalState, canProceed?: (this: ModalState) => boolean): void {
            if (canProceed && !canProceed.call(this)) return;
            if (this.modalStep < this.modalSteps.length - 1) {
                this.modalStep++;
            }
        },

        prevModalStep(this: ModalState): void {
            if (this.modalStep > 0) {
                this.modalStep--;
            }
        },

        goToModalStep(this: ModalState, index: number): void {
            if (index >= 0 && index < this.modalSteps.length) {
                this.modalStep = index;
            }
        },

        get modalSizeClass(): string {
            return sizeClasses[this.modalSize] ?? sizeClasses.lg;
        },

        get isFirstModalStep(): boolean {
            return this.modalStep === 0;
        },

        get isLastModalStep(): boolean {
            return this.modalSteps.length === 0 || this.modalStep === this.modalSteps.length - 1;
        },

        get hasModalSteps(): boolean {
            return this.modalSteps.length > 0;
        },

        get currentModalStepLabel(): string {
            if (this.modalSteps.length === 0) return '';
            return this.modalSteps[this.modalStep] ?? '';
        },

        get modalStepCount(): number {
            return this.modalSteps.length;
        },
    };
}

/**
 * Install the modal mixin on `window.Nebula.modal`. Idempotent.
 */
export function installModal(): void {
    const current = (window.Nebula ?? {}) as Partial<import('./types').NebulaGlobal>;
    window.Nebula = Object.assign({}, current, {
        modal: (config?: ModalConfig) => createModal(config ?? {}) as unknown as Record<string, unknown>,
    }) as import('./types').NebulaGlobal;
}
