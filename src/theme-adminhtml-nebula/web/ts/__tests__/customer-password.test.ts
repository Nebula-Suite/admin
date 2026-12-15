import { describe, expect, it } from 'vitest';

import { createCustomerPassword } from '../pages/customer-password';

/**
 * The generator is the only real logic in this component, and it is the part
 * that decides whether the feature produces strong passwords or Welcome123.
 */
describe('nebulaCustomerPassword generate()', () => {
    const component = () =>
        createCustomerPassword({
            customerId: 42,
            url: '/nebula/customer_password/set',
            formKey: 'k',
            minLength: 8,
            locked: false,
        });

    it('produces twenty characters', () => {
        const state = component();
        state.generate();

        expect(state.password).toHaveLength(20);
    });

    /**
     * By construction rather than by luck. A generator that satisfies the class
     * rule most of the time hands the administrator a refusal now and then, for
     * a value they did not choose.
     */
    it('always draws on all four character classes', () => {
        for (let attempt = 0; attempt < 50; attempt++) {
            const state = component();
            state.generate();

            expect(state.password).toMatch(/[a-z]/);
            expect(state.password).toMatch(/[A-Z]/);
            expect(state.password).toMatch(/[0-9]/);
            expect(state.password).toMatch(/[^a-zA-Z0-9]/);
        }
    });

    /**
     * This value gets read down a telephone. l, I, 1, O and 0 cost the call more
     * than they add in entropy at twenty characters.
     */
    it('leaves out the glyphs that get misheard', () => {
        for (let attempt = 0; attempt < 50; attempt++) {
            const state = component();
            state.generate();

            expect(state.password).not.toMatch(/[lI1O0]/);
        }
    });

    it('does not put the guaranteed characters in the same place every time', () => {
        const prefixes = new Set<string>();

        for (let attempt = 0; attempt < 50; attempt++) {
            const state = component();
            state.generate();
            prefixes.add(state.password.slice(0, 4));
        }

        expect(prefixes.size).toBeGreaterThan(1);
    });

    it('reveals what it generated, because an unreadable password helps nobody', () => {
        const state = component();
        expect(state.revealed).toBe(false);

        state.generate();

        expect(state.revealed).toBe(true);
    });

    it('starts masked, and the reveal is a deliberate act', () => {
        const state = component();

        expect(state.revealed).toBe(false);

        state.toggleReveal();
        expect(state.revealed).toBe(true);

        state.toggleReveal();
        expect(state.revealed).toBe(false);
    });
});
