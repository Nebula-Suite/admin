/**
 * The reveal-before-save eye on an obscured config field (#324).
 *
 * The contract under test: the eye reveals the typed, unsaved value only. A
 * saved value never reaches the browser (the element renders the `******`
 * placeholder), so the component must refuse to reveal anything until the
 * value differs from what the server rendered, and must obscure again the
 * moment it does not.
 */

import { beforeEach, describe, expect, it } from 'vitest';
import { createNebulaObscureField } from '../components/config-form';

interface TestObscureField {
    $el: HTMLElement;
    revealed: boolean;
    dirty: boolean;
    input: HTMLInputElement | null;
    init(): void;
    toggle(): void;
}

/**
 * @param {string} initial The value the server rendered into the input.
 * @returns {{ state: TestObscureField, input: HTMLInputElement }} A mounted component.
 */
function mount(initial: string): { state: TestObscureField; input: HTMLInputElement } {
    const wrap = document.createElement('div');
    wrap.className = 'nebula-obscure-value';
    wrap.innerHTML = `<input type="password" value="${initial}"><button type="button"></button>`;
    document.body.appendChild(wrap);

    const state = createNebulaObscureField() as unknown as TestObscureField;
    state.$el = wrap;
    state.init();

    return { state, input: wrap.querySelector('input') as HTMLInputElement };
}

/**
 * @param {HTMLInputElement} input The adopted input.
 * @param {string} value What the admin's typing leaves in the field.
 */
function type(input: HTMLInputElement, value: string): void {
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
}

beforeEach(() => {
    document.body.innerHTML = '';
});

describe('nebulaObscureField', () => {
    it('starts obscured and refuses to reveal a pristine saved field', () => {
        const { state, input } = mount('******');

        expect(state.dirty).toBe(false);
        state.toggle();
        expect(state.revealed).toBe(false);
        expect(input.type).toBe('password');
    });

    it('reveals typed input once the value differs from what was rendered', () => {
        const { state, input } = mount('******');

        type(input, 'sk-live-actual-key');
        expect(state.dirty).toBe(true);

        state.toggle();
        expect(state.revealed).toBe(true);
        expect(input.type).toBe('text');

        state.toggle();
        expect(state.revealed).toBe(false);
        expect(input.type).toBe('password');
    });

    it('obscures again when typing returns the field to the rendered value', () => {
        const { state, input } = mount('******');

        type(input, 'sk-live-actual-key');
        state.toggle();
        expect(input.type).toBe('text');

        type(input, '******');
        expect(state.dirty).toBe(false);
        expect(state.revealed).toBe(false);
        expect(input.type).toBe('password');
    });

    it('treats any typing into a never-saved (empty) field as revealable', () => {
        const { state, input } = mount('');

        expect(state.dirty).toBe(false);
        type(input, 'a');
        expect(state.dirty).toBe(true);

        state.toggle();
        expect(input.type).toBe('text');
    });

    it('refuses to toggle a disabled input, whatever was typed first', () => {
        const { state, input } = mount('******');

        type(input, 'sk-live-actual-key');
        input.disabled = true;

        state.toggle();
        expect(state.revealed).toBe(false);
        expect(input.type).toBe('password');
    });
});
