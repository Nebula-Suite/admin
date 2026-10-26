/**
 * A multiselect runs its own rules (Siteation/Nebula-Admin#416).
 *
 * A field validates only its own control, and a multiselect's inputs all sit inside the nested
 * `nebulaMultiselectUi` component, so it found no control of its own and passed every save: the first
 * multiselect declaring `required` would have saved empty. With no own control it now checks its value
 * and anchors the message on its root.
 */

import { beforeEach, describe, expect, it } from 'vitest';
import { createBaseField } from '../fields/base';
import { installValidate } from '../validate';

interface TestField {
    $el?: HTMLElement;
    value: unknown;
    validate(): boolean;
}

/** The markup `field/multiselect.phtml` renders in list mode: every input inside the nested component. */
function multiselect(config: Record<string, unknown>): { field: TestField; root: HTMLElement } {
    const row = document.createElement('div');
    row.className = 'nebula-form-row';
    row.innerHTML = '<label>Websites *</label>'
        + '<div x-data="nebulaField_multiselect({})"><div x-data="nebulaMultiselectUi({})"><input type="text"></div></div>';
    document.body.appendChild(row);
    const root = row.querySelector<HTMLElement>('[x-data^="nebulaField_multiselect"]') as HTMLElement;

    const field = createBaseField(config) as unknown as TestField;
    field.$el = root;

    return { field, root };
}

describe('multiselect validation', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        installValidate();
        expect(typeof window.Nebula?.validateValue).toBe('function');
    });

    it('refuses an empty selection when it declares required, and says so on the field', () => {
        const { field, root } = multiselect({ fieldName: 'website_ids', value: [], validation: { required: true } });

        expect(field.validate()).toBe(false);
        expect(root.classList.contains('nebula-field-error')).toBe(true);
        expect(root.parentElement?.querySelector('.nebula-field-error-msg')?.textContent).toMatch(/Websites/);
    });

    it('passes once something is selected, and clears the message', () => {
        const { field, root } = multiselect({ fieldName: 'website_ids', value: [], validation: { required: true } });
        field.validate();

        field.value = ['1'];
        expect(field.validate()).toBe(true);
        expect(root.classList.contains('nebula-field-error')).toBe(false);
        expect(root.parentElement?.querySelector('.nebula-field-error-msg')).toBeNull();
    });

    /**
     * In tree mode the only input the field owns is the option search box, which is hidden on a short list.
     * A message anchored there was invisible: the save was refused with nothing on screen.
     */
    it('puts the message on the field in tree mode, not in the search box beside it', () => {
        const row = document.createElement('div');
        row.innerHTML = '<label>Store View *</label><div x-data="nebulaField_multiselect({})">'
            + '<div class="toolbar" hidden><input type="text" class="search"></div></div>';
        document.body.appendChild(row);
        const root = row.querySelector<HTMLElement>('[x-data]') as HTMLElement;
        const field = createBaseField({ fieldName: 'store_id', value: [], validation: { required: true } }) as unknown as TestField;
        field.$el = root;

        expect(field.validate()).toBe(false);
        expect(root.classList.contains('nebula-field-error')).toBe(true);
        expect(row.querySelector('.toolbar .nebula-field-error-msg')).toBeNull();
        expect(row.querySelector(':scope > .nebula-field-error-msg')?.textContent).toMatch(/Store View/);
    });

    it('still passes an empty multiselect that declares no rule', () => {
        const { field } = multiselect({ fieldName: 'website_ids', value: [] });

        expect(field.validate()).toBe(true);
    });
});
