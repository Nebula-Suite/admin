import { beforeAll, beforeEach, describe, expect, it } from 'vitest';
import { bootScopeHint } from '../components/scope-hint';

function mount(): { trigger: HTMLElement; panel: HTMLElement } {
    document.body.innerHTML = `
        <div class="scopehint-popover">
            <button type="button" class="scopehint-trigger" aria-expanded="false"><span class="scopehint-badge">1</span></button>
            <div class="scopehint-panel" hidden><button type="button" class="scopehint-close">x</button></div>
        </div>
        <p id="elsewhere">elsewhere</p>`;
    return {
        trigger: document.querySelector<HTMLElement>('.scopehint-trigger')!,
        panel: document.querySelector<HTMLElement>('.scopehint-panel')!,
    };
}

describe('scope hint popover', () => {
    beforeAll(() => bootScopeHint());
    beforeEach(() => { document.body.innerHTML = ''; });

    it('opens on the badge and keeps aria-expanded in step', () => {
        const { trigger, panel } = mount();
        trigger.querySelector<HTMLElement>('.scopehint-badge')!.click();
        expect(panel.hidden).toBe(false);
        expect(trigger.getAttribute('aria-expanded')).toBe('true');
    });

    it('closes on the badge again, the close button, an outside click and Escape', () => {
        const { trigger, panel } = mount();
        trigger.click();
        trigger.click();
        expect(panel.hidden).toBe(true);
        trigger.click();
        panel.querySelector<HTMLElement>('.scopehint-close')!.click();
        expect(panel.hidden).toBe(true);
        trigger.click();
        document.getElementById('elsewhere')!.click();
        expect(panel.hidden).toBe(true);
        trigger.click();
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        expect(panel.hidden).toBe(true);
        expect(trigger.getAttribute('aria-expanded')).toBe('false');
    });
});
