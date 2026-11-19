import { describe, expect, it } from 'vitest';
import { installUpsell } from '../upsell';

/**
 * Same second-Escape reconciliation as confirm/prompt: a close that bypasses the template's
 * `@cancel.prevent` must still leave the store closed, or the next upsell() is a no-op.
 */
describe('installUpsell — a native close reconciles the store', () => {
    it('closes the store when the dialog closes on its own, and reopens next time', () => {
        document.body.innerHTML = '';
        const store = installUpsell();

        store.show({ title: 'Pro', message: 'm', ctaUrl: 'https://example.com' } as never);
        const dlg = document.getElementById('nebula-upsell-dialog') as HTMLDialogElement;
        expect(store.open).toBe(true);
        expect(dlg.open).toBe(true);

        dlg.close();
        expect(store.open).toBe(false);

        store.show({ title: 'Pro', message: 'm', ctaUrl: 'https://example.com' } as never);
        expect(store.open).toBe(true);
        expect((document.getElementById('nebula-upsell-dialog') as HTMLDialogElement).open).toBe(true);
    });
});

describe('installUpsell — dialog on demand', () => {
    it('renders no dialog until opened and removes it on close', () => {
        document.body.innerHTML = '';
        const store = installUpsell();
        expect(document.getElementById('nebula-upsell-dialog')).toBeNull();

        store.show({ title: 'T', message: 'M', ctaUrl: 'https://example.com/pro' } as never);
        const dlg = document.getElementById('nebula-upsell-dialog') as HTMLDialogElement;
        expect(dlg.querySelector('#nebula-upsell-title')?.textContent).toBe('T');
        expect(dlg.querySelector('[data-nebula-upsell-cta]')?.getAttribute('href')).toBe('https://example.com/pro');
        expect(dlg.querySelector('[data-nebula-upsell-cta]')?.textContent).toBe('Upgrade to Nebula Pro');

        (dlg.querySelector('[data-nebula-upsell-dismiss]') as HTMLElement).click();
        expect(store.open).toBe(false);
        expect(document.getElementById('nebula-upsell-dialog')).toBeNull();
    });

    it('never turns a non-http CTA url into a link', () => {
        document.body.innerHTML = '';
        installUpsell().show({ title: 'T', message: 'M', ctaUrl: 'javascript:alert(1)' } as never);
        expect(document.querySelector('[data-nebula-upsell-cta]')?.hasAttribute('href')).toBe(false);
    });
});
