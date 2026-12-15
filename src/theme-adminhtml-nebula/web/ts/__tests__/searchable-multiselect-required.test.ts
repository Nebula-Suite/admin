/**
 * A required multiselect attribute on the product form refuses an empty save, as core's product form does
 * ("This is a required field."). The EAV renderer draws it with `snippet/searchable_multiselect.phtml`, which
 * posted through its own inputs and had no model, so the form's validation never saw it and saved it empty.
 */

import { beforeEach, describe, expect, it } from 'vitest';
import { createModelStore } from '../models';
import { registerSearchableMultiselect, validateSelection } from '../components/searchable-multiselect';
import { installValidate } from '../validate';

function field(required: boolean, selected: string[], inert = false) {
    const row = document.createElement('div');
    row.innerHTML = `<div${inert ? ' inert' : ''}><div class="picker"><input type="text"></div></div>`;
    document.body.appendChild(row);
    const root = row.querySelector('.picker') as HTMLElement;

    return { state: { fieldName: 'product[style_general][]', label: 'Style', required, selectedValues: selected, $el: root }, root };
}

describe('required multiselect attribute', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        installValidate();
        expect(typeof window.Nebula?.validateValue).toBe('function');
    });

    it('refuses nothing selected and says so beside the field', () => {
        const { state, root } = field(true, []);

        expect(validateSelection(state)).toBe(false);
        expect(root.classList.contains('nebula-field-error')).toBe(true);
        expect(root.parentElement?.querySelector('.nebula-field-error-msg')?.textContent).toBe('Style is required');
    });

    it('passes a selection and clears the message', () => {
        const { state, root } = field(true, []);
        validateSelection(state);
        state.selectedValues = ['4'];

        expect(validateSelection(state)).toBe(true);
        expect(root.classList.contains('nebula-field-error')).toBe(false);
    });

    it('leaves an optional one alone, and one that inherits its default at a store view', () => {
        expect(validateSelection(field(false, []).state)).toBe(true);
        expect(validateSelection(field(true, [], true).state)).toBe(true);
    });

    it('blocks the form: the component registers a model the form validates, and it posts nothing', () => {
        const store = createModelStore();
        const factories: Record<string, (config: Record<string, unknown>) => Record<string, unknown>> = {};
        (window as unknown as { Alpine: unknown }).Alpine = {
            data: (name: string, factory: (config: Record<string, unknown>) => Record<string, unknown>) => { factories[name] = factory; },
            store: () => store,
        };
        registerSearchableMultiselect();
        const component = factories.nebulaMultiselect?.({ fieldName: 'product[style_general][]', label: 'Style', required: true, selected: [] }) as
            Record<string, unknown> & { init(): void };
        component.$el = field(true, []).root;
        component.init();

        expect(store.validateAll()).toBe(false);
        expect(store.debug()['multiselect:product[style_general][]']).toEqual([]);

        (component as unknown as { selectedValues: string[] }).selectedValues = ['4'];
        expect(store.validateAll()).toBe(true);
        delete (window as unknown as { Alpine?: unknown }).Alpine;
    });
});
