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

/**
 * Mount the grouped config popover: three chip links.
 *
 * @returns The trigger, panel and chips.
 */
function mountGrouped(): { trigger: HTMLElement; panel: HTMLElement; chips: HTMLElement[] } {
    document.body.innerHTML = `
        <div class="scopehint-popover nebula-scopehint">
            <button type="button" class="scopehint-trigger" aria-expanded="false">2 values</button>
            <div class="scopehint-panel scopehint-menu" hidden>
                <a class="scopehint-chip" href="#row_field_1">Edit in One</a>
                <a class="scopehint-chip" href="#row_field_2">Edit in Two</a>
                <a class="scopehint-chip" href="#row_field_3">Edit in Three</a>
            </div>
        </div>`;
    return {
        trigger: document.querySelector<HTMLElement>('.scopehint-trigger')!,
        panel: document.querySelector<HTMLElement>('.scopehint-panel')!,
        chips: Array.from(document.querySelectorAll<HTMLElement>('.scopehint-chip')),
    };
}

/**
 * Press a key on the focused element.
 *
 * @param key The `KeyboardEvent.key` value.
 */
function press(key: string): void {
    (document.activeElement ?? document.body).dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }));
}

describe('scope hint chips', () => {
    beforeEach(() => { document.body.innerHTML = ''; });

    it('renders each chip as a link to its scope', () => {
        const { chips } = mountGrouped();
        expect(chips.map((c) => c.getAttribute('href'))).toEqual(['#row_field_1', '#row_field_2', '#row_field_3']);
    });

});

describe('scope hint keyboard', () => {
    beforeEach(() => { document.body.innerHTML = ''; });

    it('moves focus to the first chip when opened', () => {
        const { trigger, chips } = mountGrouped();
        trigger.click();
        expect(document.activeElement).toBe(chips[0]!);
    });

    it('opens on ArrowDown from the badge', () => {
        const { trigger, panel, chips } = mountGrouped();
        trigger.focus();
        press('ArrowDown');
        expect(panel.hidden).toBe(false);
        expect(trigger.getAttribute('aria-expanded')).toBe('true');
        expect(document.activeElement).toBe(chips[0]!);
    });

    it('moves through the chips with the arrow keys and stops at the ends', () => {
        const { trigger, chips } = mountGrouped();
        trigger.click();
        press('ArrowDown');
        expect(document.activeElement).toBe(chips[1]!);
        press('ArrowRight');
        press('ArrowDown');
        expect(document.activeElement).toBe(chips[2]!);
        press('ArrowUp');
        expect(document.activeElement).toBe(chips[1]!);
        press('End');
        expect(document.activeElement).toBe(chips[2]!);
        press('Home');
        expect(document.activeElement).toBe(chips[0]!);
        press('ArrowUp');
        expect(document.activeElement).toBe(chips[0]!);
    });

    it('closes on Escape and returns focus to the badge', () => {
        const { trigger, panel, chips } = mountGrouped();
        trigger.click();
        chips[1]!.focus();
        press('Escape');
        expect(panel.hidden).toBe(true);
        expect(trigger.getAttribute('aria-expanded')).toBe('false');
        expect(document.activeElement).toBe(trigger);
    });

    it('pins the panel under the badge with fixed coordinates when opened', () => {
        const { trigger, panel } = mountGrouped();
        trigger.click();
        expect(panel.style.top).toMatch(/px$/);
        expect(panel.style.left).toMatch(/px$/);
    });
});
