/**
 * Removing a custom option, and removing one value of one.
 *
 * The card's delete used to be a bare `×` with no accessible name beside a
 * labelled Edit, and there was no way at all to drop a single value without
 * opening the wizard for its option (#77). Two behaviours came out of that and
 * both are easy to get subtly wrong:
 *
 *   - the confirm is scoped to an option that exists on the record. Nothing is
 *     destroyed until the product is saved, so a dialog on an option added a
 *     moment ago is friction on a change that undoes itself by not saving.
 *   - removing a value edits the same array `serialize()` reads, so it has to
 *     leave the remaining values and every other option alone.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createCustomOptions } from '../pages/custom-options';

interface ConfirmSpy {
    calls: number;
    answer: boolean;
}

const confirmSpy: ConfirmSpy = { calls: 0, answer: true };

function option(overrides: Record<string, unknown> = {}): Record<string, unknown> {
    return {
        option_id: 991,
        title: 'Colour',
        type: 'drop_down',
        is_require: 1,
        sort_order: 1,
        price: '',
        price_type: 'fixed',
        sku: '',
        max_characters: '',
        file_extension: '',
        values: [
            { option_type_id: 1, title: 'Red', price: '2.50', price_type: 'fixed', sku: 'R', sort_order: 1 },
            { option_type_id: 2, title: 'Blue', price: '0', price_type: 'fixed', sku: 'B', sort_order: 2 },
            { option_type_id: 3, title: 'Green', price: '1', price_type: 'fixed', sku: 'G', sort_order: 3 },
        ],
        ...overrides,
    };
}

function build(options: Array<Record<string, unknown>>) {
    return createCustomOptions({ existingOptions: options as never });
}

beforeEach(() => {
    confirmSpy.calls = 0;
    confirmSpy.answer = true;
    (window as unknown as { Nebula: Record<string, unknown> }).Nebula = {
        confirm: vi.fn(async () => {
            confirmSpy.calls += 1;
            return confirmSpy.answer;
        }),
    };
});

describe('removeOption', () => {
    it('asks before dropping an option that exists on the record', async () => {
        const state = build([option()]);

        await state.removeOption(0);

        expect(confirmSpy.calls).toBe(1);
        expect(state.options).toHaveLength(0);
    });

    it('keeps the option when the confirm is declined', async () => {
        const state = build([option()]);
        confirmSpy.answer = false;

        await state.removeOption(0);

        expect(state.options).toHaveLength(1);
    });

    it('does not ask for an option added in this session', async () => {
        const state = build([option({ option_id: null, values: [] })]);

        await state.removeOption(0);

        expect(confirmSpy.calls).toBe(0);
        expect(state.options).toHaveLength(0);
    });

    it('ignores an index that is not in the list', async () => {
        const state = build([option()]);

        await state.removeOption(7);

        expect(confirmSpy.calls).toBe(0);
        expect(state.options).toHaveLength(1);
    });
});

describe('removeOptionValue', () => {
    it('drops one value and leaves the rest in order', () => {
        const state = build([option()]);

        state.removeOptionValue(0, 1);

        expect(state.options[0]?.values.map((v) => v.title)).toEqual(['Red', 'Green']);
    });

    it('does not touch the other options', () => {
        const state = build([option(), option({ option_id: 992, title: 'Size' })]);

        state.removeOptionValue(0, 0);

        expect(state.options[1]?.values).toHaveLength(3);
    });

    it('never confirms — one row is cheap to put back, as it is in the wizard', () => {
        const state = build([option()]);

        state.removeOptionValue(0, 0);

        expect(confirmSpy.calls).toBe(0);
    });

    it('is a no-op for an option or a value that is not there', () => {
        const state = build([option()]);

        state.removeOptionValue(9, 0);
        state.removeOptionValue(0, 9);

        expect(state.options[0]?.values).toHaveLength(3);
    });
});
