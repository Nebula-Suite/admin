/**
 * The shared field base — specifically, that a disabled field is left out of
 * both halves of the submit contract.
 *
 * `serialize()` has always skipped disabled fields; `validate()` did not, so a
 * field that was required, empty and disabled failed validation forever and
 * blocked the save with no error the admin could act on. A dynamically-priced
 * bundle is exactly that shape: `disabledWhen` disables Price, Price is
 * required, and the product could not be saved at all. See OPEN-WAVES D28.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createBaseField } from '../fields/base';

interface TestField {
    $el?: HTMLElement;
    disabled: boolean;
    value: unknown;
    fieldName: string;
    validate(): boolean;
    serialize(): { name: string; value: unknown }[];
}

function fieldWithRow(config: Record<string, unknown>): TestField {
    const row = document.createElement('div');
    row.className = 'nebula-form-row';
    row.innerHTML = '<label>Price *</label><input data-validate>';
    document.body.appendChild(row);

    const field = createBaseField(config) as unknown as TestField;
    field.$el = row;

    return field;
}

describe('base field validation', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        (window as unknown as { Nebula: Record<string, unknown> }).Nebula = {
            // Stands in for the real validator: this field is required and empty.
            validateField: vi.fn(() => false),
        };
    });

    it('does not validate a disabled field', () => {
        const field = fieldWithRow({ fieldName: 'product[price]', required: true, disabled: true, value: '' });

        expect(field.validate()).toBe(true);
        expect(window.Nebula?.validateField).not.toHaveBeenCalled();
    });

    it('still validates an enabled field', () => {
        const field = fieldWithRow({ fieldName: 'product[price]', required: true, disabled: false, value: '' });

        expect(field.validate()).toBe(false);
        expect(window.Nebula?.validateField).toHaveBeenCalledOnce();
    });

    /**
     * "Use Default Value" wraps the field it speaks for, so its own model's element contains another
     * field's control. It validated that control as if it were its own: a dynamic bundle's disabled,
     * empty Price failed as "Price is required" and the store view could not be saved.
     */
    it('validates only its own control, never one inside a nested field', () => {
        const wrapper = document.createElement('div');
        wrapper.setAttribute('x-data', 'nebulaField_checkbox({})');
        wrapper.innerHTML = '<div x-data="nebulaField_number({})"><input data-validate="required" disabled></div>'
            + '<label><input type="checkbox"></label>';
        document.body.appendChild(wrapper);

        const useDefault = createBaseField({ fieldName: 'use_default[price]', value: false }) as unknown as TestField;
        useDefault.$el = wrapper;

        expect(useDefault.validate()).toBe(true);
        expect(window.Nebula?.validateField).not.toHaveBeenCalled();
    });

    it('still finds its own control beside a nested field', () => {
        const root = document.createElement('div');
        root.setAttribute('x-data', 'nebulaField_text({})');
        root.innerHTML = '<div x-data="other({})"><input id="nested" data-validate="required"></div>'
            + '<input id="own" data-validate="required">';
        document.body.appendChild(root);

        const field = createBaseField({ fieldName: 'product[name]', value: '' }) as unknown as TestField;
        field.$el = root;

        expect(field.validate()).toBe(false);
        expect((vi.mocked(window.Nebula!.validateField!).mock.calls[0]?.[0] as HTMLElement | undefined)?.id).toBe('own');
    });

    it('keeps validate() and serialize() agreeing about what is submitted', () => {
        // The bug was the two disagreeing: nothing is sent for a disabled field,
        // so nothing about it can be worth blocking the save.
        const field = fieldWithRow({ fieldName: 'product[price]', required: true, disabled: true, value: '' });

        expect(field.serialize()).toEqual([]);
        expect(field.validate()).toBe(true);
    });
});
