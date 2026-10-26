import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createStepper, type StepperConfig, type StepperState } from '../components/stepper';

/**
 * Build a stepper wired to a real input, the way the partial renders it.
 *
 * @param {string} value Server-rendered value on the input.
 * @param {StepperConfig} config Bounds and granularity.
 * @returns {{ s: StepperState, input: HTMLInputElement }} The component and its field.
 */
function mount(
    value: string,
    config: StepperConfig = {}
): { s: StepperState; input: HTMLInputElement } {
    const root = document.createElement('div');
    const input = document.createElement('input');
    input.type = 'text';
    input.value = value;
    root.appendChild(input);
    document.body.appendChild(root);

    const s = createStepper(config);
    s.$el = root;
    s.init();

    return { s, input };
}

beforeEach(() => {
    document.body.innerHTML = '';
});

describe('createStepper', () => {
    it('takes its starting value from the input, not from the config', () => {
        const { s } = mount('7', { min: 0, max: 9 });

        expect(s.value).toBe('7');
        expect(s.current).toBe(7);
    });

    it('steps by the configured step and writes back to the input', () => {
        const { s, input } = mount('2', { max: 10, step: 1 });

        s.stepBy(1);
        expect(s.value).toBe('3');
        expect(input.value).toBe('3');

        s.stepBy(-1);
        expect(input.value).toBe('2');
    });

    it('still writes to the input when $el has moved to the button', () => {
        // Alpine injects $el per element, so a method reached from @click on the
        // minus button sees the button. Resolving the field on every call made
        // the buttons move the component's state and leave the posted value
        // behind; the field is resolved once in init() for that reason.
        const { s, input } = mount('2', { max: 10 });
        s.$el = document.createElement('button');

        s.stepBy(1);

        expect(input.value).toBe('3');
    });

    /**
     * `x-model` on a text field listens for `input`, and the page binders that predate
     * this component listen for `change`. A model-bound host needs the first, the sales
     * screens need the second, and dispatching only one leaves the other host deaf.
     */
    it('dispatches both input and change, in that order', () => {
        const { s, input } = mount('2', { max: 10 });
        const seen: string[] = [];
        input.addEventListener('input', () => seen.push('input'));
        input.addEventListener('change', () => seen.push('change'));

        s.stepBy(1);

        expect(seen).toEqual(['input', 'change']);
    });

    /**
     * The other direction for a bound host: the partial renders
     * `x-effect="syncFrom(expr)"`, so a model changed anywhere reaches the bounds.
     */
    it('takes a value the host owns', () => {
        const { s } = mount('', { min: 1, max: 9 });
        expect(s.value).toBe('');

        s.syncFrom(6);
        expect(s.value).toBe('6');
        expect(s.current).toBe(6);
        expect(s.canIncrease).toBe(true);
    });

    it('ignores an empty sync so an unset model does not clobber the field', () => {
        const { s } = mount('4', { min: 1 });
        s.syncFrom(null);
        s.syncFrom(undefined);
        s.syncFrom('');
        expect(s.value).toBe('4');
    });

    /**
     * The loop this would otherwise close: a press writes the input, `input` fires,
     * `x-model` updates the model, the effect re-runs and calls back in. Landing on
     * the same string has to end it.
     */
    it('does not re-enter when the sync lands on the value it just published', () => {
        const { s, input } = mount('2', { max: 10 });
        let changes = 0;
        input.addEventListener('change', () => { changes += 1; });

        s.stepBy(1);
        expect(changes).toBe(1);

        s.syncFrom(3);
        s.syncFrom('3');
        expect(changes).toBe(1);
        expect(s.value).toBe('3');
    });

    it('dispatches a bubbling change so the page binders still fire', () => {
        const { s, input } = mount('2', { max: 10 });
        const seen = vi.fn();
        document.addEventListener('change', seen);

        s.stepBy(1);

        expect(seen).toHaveBeenCalledTimes(1);
        document.removeEventListener('change', seen);
    });

    it('does not dispatch change when the value did not move', () => {
        const { s } = mount('4', { min: 0, max: 4 });
        const seen = vi.fn();
        document.addEventListener('change', seen);

        s.stepBy(1);

        expect(seen).not.toHaveBeenCalled();
        document.removeEventListener('change', seen);
    });

    it('clamps to the bounds', () => {
        const { s } = mount('4', { min: 1, max: 4 });

        s.stepBy(1);
        expect(s.value).toBe('4');

        s.value = '1';
        s.stepBy(-1);
        expect(s.value).toBe('1');
    });

    it('reports whether each direction is still available', () => {
        const { s } = mount('4', { min: 0, max: 4 });

        expect(s.canIncrease).toBe(false);
        expect(s.canDecrease).toBe(true);

        s.value = '0';
        expect(s.canIncrease).toBe(true);
        expect(s.canDecrease).toBe(false);
    });

    it('treats a null max as unbounded', () => {
        const { s } = mount('99', { min: 0, max: null });

        expect(s.canIncrease).toBe(true);
        s.stepBy(1);
        expect(s.value).toBe('100');
    });

    it('leaves a half-typed value alone until blur', () => {
        const { s } = mount('1', { min: 1, max: 4 });

        // "10" on the way to being retyped: clamping here would eat the second
        // keystroke on every row whose max is a single digit.
        s.onInput('10');
        expect(s.value).toBe('10');

        s.normalise();
        expect(s.value).toBe('4');
    });

    it('falls back to the minimum when the field is emptied', () => {
        const { s, input } = mount('3', { min: 0, max: 5 });

        s.onInput('');
        s.normalise();

        expect(s.value).toBe('0');
        expect(input.value).toBe('0');
    });

    it('keeps decimals when asked and drops trailing zeros', () => {
        const { s } = mount('1.5', { min: 0, max: 10, step: 0.5, decimals: 2 });

        s.stepBy(1);
        expect(s.value).toBe('2');

        s.stepBy(-1);
        expect(s.value).toBe('1.5');
    });

    it('rounds a fractional value to whole numbers when decimals is 0', () => {
        const { s } = mount('1.4', { min: 0, max: 10 });

        s.normalise();
        expect(s.value).toBe('1');
    });
});
