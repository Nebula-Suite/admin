import { describe, expect, it } from 'vitest';
import { createModal, revealAncestorPanels } from '../modal';
import type { ModalState } from '../types';

/**
 * A <dialog> inside a collapsed <details> opens at 0x0 and paints nothing while
 * every observable reports success (#136). The guard expands the ancestors, so
 * a dialog can always be opened programmatically regardless of panel state.
 */
describe('revealAncestorPanels', () => {
    it('expands every collapsed ancestor details, nested included', () => {
        document.body.innerHTML = `
            <details id="outer"><summary>o</summary>
                <details id="inner"><summary>i</summary>
                    <dialog id="dlg"></dialog>
                </details>
            </details>`;
        const dlg = document.getElementById('dlg') as HTMLDialogElement;

        revealAncestorPanels(dlg);

        expect((document.getElementById('inner') as HTMLDetailsElement).open).toBe(true);
        expect((document.getElementById('outer') as HTMLDetailsElement).open).toBe(true);
    });

    it('leaves an already-open panel alone and touches nothing else', () => {
        document.body.innerHTML = `
            <details id="unrelated"><summary>u</summary></details>
            <details id="panel" open><summary>p</summary>
                <dialog id="dlg"></dialog>
            </details>`;
        const dlg = document.getElementById('dlg') as HTMLDialogElement;

        revealAncestorPanels(dlg);

        expect((document.getElementById('panel') as HTMLDetailsElement).open).toBe(true);
        expect((document.getElementById('unrelated') as HTMLDetailsElement).open).toBe(false);
    });

    it('is a no-op for a dialog outside any details', () => {
        document.body.innerHTML = '<dialog id="dlg"></dialog>';
        const dlg = document.getElementById('dlg') as HTMLDialogElement;

        expect(() => revealAncestorPanels(dlg)).not.toThrow();
    });
});

/**
 * The mixin drives a native <dialog>. Templates route Escape through
 * `@cancel.prevent="closeModal()"`, which Chrome skips on the second Escape; the
 * `close` listener attached in openModal() is what keeps `modalOpen` truthful.
 */
describe('createModal — a native close reconciles modalOpen', () => {
    function mount(): { state: ModalState; dialog: HTMLDialogElement } {
        document.body.innerHTML = '<div id="host"><dialog id="m"></dialog></div>';
        const dialog = document.getElementById('m') as HTMLDialogElement;
        const state = createModal() as ModalState & Record<string, unknown>;
        state.$refs = { nebulaModal: dialog };
        state.$nextTick = (fn: () => void) => fn();
        state.$el = document.getElementById('host') as HTMLElement;
        return { state, dialog };
    }

    it('opens the dialog and follows a close it did not initiate', () => {
        const { state, dialog } = mount();

        state.openModal();
        expect(state.modalOpen).toBe(true);
        expect(dialog.open).toBe(true);

        dialog.close();
        expect(state.modalOpen).toBe(false);

        state.openModal();
        expect(state.modalOpen).toBe(true);
        expect(dialog.open).toBe(true);
    });

    it('closeModal() still closes the dialog and does not double-fire', () => {
        const { state, dialog } = mount();
        let closes = 0;
        dialog.addEventListener('close', () => closes++);

        state.openModal();
        state.closeModal();

        expect(state.modalOpen).toBe(false);
        expect(dialog.open).toBe(false);
        expect(closes).toBe(1);
    });
});
