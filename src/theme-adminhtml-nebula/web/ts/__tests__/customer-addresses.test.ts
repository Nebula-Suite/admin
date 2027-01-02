import { beforeEach, describe, expect, it } from 'vitest';

import { createCustomerAddresses } from '../pages/customer-addresses';

const stored = [
    { id: '1', firstname: 'Ann', lastname: 'One', street: ['A 1', 'floor 2', 'door 3'], city: 'Utrecht', telephone: '1', country_id: 'NL' },
    { id: '5', firstname: 'Bea', lastname: 'Two', street: 'B 1\nB 2', city: 'Zwolle', telephone: '2', country_id: 'NL' },
];

/** @returns The address component of a customer with two stored addresses. */
function component() {
    const state = createCustomerAddresses({
        existingAddresses: stored.map((a) => ({ ...a })),
        defaultBilling: '5',
        defaultShipping: null,
        regionsByCountry: { US: [{ value: '12', label: 'California' }] },
    });
    state.openModal = () => undefined;
    state.closeModal = () => undefined;
    return state;
}

const names = (state: ReturnType<typeof component>) => state.serialize().map((p) => p.name);
const valueOf = (state: ReturnType<typeof component>, name: string) =>
    state.serialize().filter((p) => p.name === name).map((p) => p.value);

describe('nebulaCustomerAddresses serialize()', () => {
    let state: ReturnType<typeof component>;

    beforeEach(() => {
        state = component();
    });

    it('posts nothing for a customer nobody changed', () => {
        expect(state.serialize()).toEqual([]);
    });

    it('posts only the edited address and keeps the street lines the dialog does not show', () => {
        state.openEditor(0);
        state.formCity = 'Gouda';
        state.saveAddress();

        expect(names(state).every((n) => n.startsWith('nebula_customer_addresses[changed][1]'))).toBe(true);
        expect(valueOf(state, 'nebula_customer_addresses[changed][1][city]')).toEqual(['Gouda']);
        expect(valueOf(state, 'nebula_customer_addresses[changed][1][street][]')).toEqual(['A 1', 'floor 2', 'door 3']);
    });

    it('names a removed address and drops its default', () => {
        state.removeAddress(1);

        expect(valueOf(state, 'nebula_customer_addresses[removed][]')).toEqual(['5']);
        expect(valueOf(state, 'nebula_customer_addresses[default_billing]')).toEqual(['']);
    });

    it('does not take the position of a new address for a stored id', () => {
        state.removeAddress(1);
        state.openEditor();
        state.formCity = 'Delft';
        state.formDefaultBilling = true;
        state.saveAddress();

        expect(state.isDefaultBilling(0)).toBe(false);
        expect(state.isDefaultBilling(1)).toBe(true);
        expect(valueOf(state, 'nebula_customer_addresses[default_billing]')).toEqual(['new_0']);
        expect(valueOf(state, 'nebula_customer_addresses[changed][new_0][city]')).toEqual(['Delft']);
    });

    it('does not post an added address that was removed again', () => {
        state.openEditor();
        state.saveAddress();
        state.removeAddress(2);

        expect(state.serialize()).toEqual([]);
    });

    it('drops the region of the previous country', () => {
        state.openEditor();
        state.formCountryId = 'US';
        state.formRegionId = '12';
        state.saveAddress();
        expect(valueOf(state, 'nebula_customer_addresses[changed][new_0][region]')).toEqual(['California']);

        state.openEditor(2);
        state.formCountryId = 'NL';
        state.clearRegion();
        state.saveAddress();
        expect(valueOf(state, 'nebula_customer_addresses[changed][new_0][region_id]')).toEqual(['']);
        expect(valueOf(state, 'nebula_customer_addresses[changed][new_0][region]')).toEqual(['']);
    });
});
