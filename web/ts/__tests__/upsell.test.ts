import { describe, expect, it } from 'vitest';
import { installUpsell } from '../upsell';

/**
 * Same second-Escape reconciliation as confirm/prompt: a close that bypasses the template's
 * `@cancel.prevent` must still leave the store closed, or the next upsell() is a no-op.
 */
describe('installUpsell — a native close reconciles the store', () => {
    it('closes the store when the dialog closes on its own, and reopens next time', () => {
        document.body.innerHTML = '<dialog id="nebula-upsell-dialog"></dialog>';
        const dlg = document.getElementById('nebula-upsell-dialog') as HTMLDialogElement;
        const store = installUpsell();

        store.show({ title: 'Pro', message: 'm' } as never);
        expect(store.open).toBe(true);
        expect(dlg.open).toBe(true);

        dlg.close();
        expect(store.open).toBe(false);

        store.show({ title: 'Pro', message: 'm' } as never);
        expect(store.open).toBe(true);
        expect(dlg.open).toBe(true);
    });
});
