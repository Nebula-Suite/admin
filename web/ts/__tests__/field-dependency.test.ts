import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createFieldDependency } from '../components/field-dependency';

/**
 * The rule has to read the value a field *stores*, not the one its control
 * holds. A bundle's `price_type` is a toggle holding a boolean, and 0 means
 * dynamic — so a rule written as `equals: "0"` has to match the switch being
 * on, not off.
 */

interface FakeModel {
    value: unknown;
    disabled?: boolean;
    trueValue?: string;
    falseValue?: string;
    serialize?: () => [];
}

/** A stand-in for Alpine: effect() runs the callback and re-runs on demand. */
function fakeAlpine(models: Record<string, FakeModel>) {
    const effects: Array<() => void> = [];
    (window as unknown as { Alpine: unknown }).Alpine = {
        effect: (fn: () => void) => {
            effects.push(fn);
            fn();
        },
        store: () => ({ get: (name: string) => models[name] ?? null }),
    };
    return () => effects.forEach((fn) => fn());
}

describe('createFieldDependency', () => {
    beforeEach(() => {
        (window as unknown as { Alpine?: unknown }).Alpine = undefined;
    });

    it('disables the target while the source holds the value', () => {
        const models: Record<string, FakeModel> = {
            'field:product[price_type]': { value: true, trueValue: '0', falseValue: '1' },
            'field:product[price]': { value: '', disabled: false },
        };
        const rerun = fakeAlpine(models);

        createFieldDependency({
            target: 'product[price]',
            field: 'product[price_type]',
            equals: '0',
        }).init();

        const price = models['field:product[price]']!;
        const priceType = models['field:product[price_type]']!;
        expect(price.disabled).toBe(true);

        // Switched to fixed price: the stored value is now 1, so price is editable.
        priceType.value = false;
        rerun();
        expect(price.disabled).toBe(false);
    });

    it('reads a plain value without a true/false pair', () => {
        const models: Record<string, FakeModel> = {
            'field:a': { value: 'x' },
            'field:b': { value: '', disabled: false },
        };
        const b = models['field:b']!;
        const a = models['field:a']!;
        const rerun = fakeAlpine(models);

        createFieldDependency({ target: 'b', field: 'a', equals: 'x' }).init();
        expect(b.disabled).toBe(true);

        a.value = 'y';
        rerun();
        expect(b.disabled).toBe(false);
    });

    it('does nothing until both models exist, rather than assuming an order', () => {
        const models: Record<string, FakeModel> = {
            'field:b': { value: '', disabled: false },
        };
        const late = models['field:b']!;
        const rerun = fakeAlpine(models);

        createFieldDependency({ target: 'b', field: 'a', equals: 'x' }).init();
        expect(late.disabled).toBe(false);

        models['field:a'] = { value: 'x' };
        rerun();
        expect(late.disabled).toBe(true);
    });

    it('disables the target while the source holds none of the listed values', () => {
        const models: Record<string, FakeModel> = {
            'field:frontend_input': { value: 'text' },
            'field:default_value_date': { value: '', disabled: false },
        };
        const input = models['field:frontend_input']!;
        const date = models['field:default_value_date']!;
        const rerun = fakeAlpine(models);

        createFieldDependency({ target: 'default_value_date', field: 'frontend_input', notIn: ['date'] }).init();
        expect(date.disabled).toBe(true);

        input.value = 'date';
        rerun();
        expect(date.disabled).toBe(false);
    });

    it('hides the row with the field when asked, so a type-specific field shows only for its type', () => {
        const models: Record<string, FakeModel> = {
            'field:frontend_input': { value: 'text' },
            'field:is_filterable': { value: '0', disabled: false },
        };
        const input = models['field:frontend_input']!;
        const rerun = fakeAlpine(models);
        const row = document.createElement('div');

        const dependency = Object.assign(
            createFieldDependency({ target: 'is_filterable', field: 'frontend_input', notIn: ['select'], hide: true }),
            { $el: row },
        );
        dependency.init();
        expect(row.hidden).toBe(true);

        input.value = 'select';
        rerun();
        expect(row.hidden).toBe(false);
    });

    it('leaves the row visible without hide', () => {
        const models: Record<string, FakeModel> = {
            'field:a': { value: 'x' },
            'field:b': { value: '', disabled: false },
        };
        fakeAlpine(models);
        const row = document.createElement('div');

        Object.assign(createFieldDependency({ target: 'b', field: 'a', equals: 'x' }), { $el: row }).init();
        expect(models['field:b']!.disabled).toBe(true);
        expect(row.hidden).toBe(false);
    });

    it('is inert when either end is not named', () => {
        const effect = vi.fn();
        (window as unknown as { Alpine: unknown }).Alpine = { effect, store: () => ({ get: () => null }) };

        createFieldDependency({ target: 'b' }).init();
        createFieldDependency({ field: 'a' }).init();
        createFieldDependency({}).init();

        expect(effect).not.toHaveBeenCalled();
    });
});
