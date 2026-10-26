import { describe, expect, it } from 'vitest';
import { createBaseField } from '../fields/base';
import { registerCheckboxField } from '../fields/checkbox';
import { registerDateField } from '../fields/date';
import { registerDatetimeField } from '../fields/datetime';
import { registerToggleField } from '../fields/toggle';
import type { NebulaFieldBase, NebulaFieldConfig } from '../types';

/**
 * A field that carries "Use Default Value" at store view keeps posting while a rule disables it.
 *
 * Core applies `use_default[<code>]` only to an attribute present in the POST, and its own form posts
 * disabled fields. A Nebula field disabled by `disabledWhen` posted nothing, so the tick was ignored
 * (Siteation/Nebula-Admin#408). Everywhere else a disabled field still posts nothing.
 */

type Factory = (config?: NebulaFieldConfig) => NebulaFieldBase;

function registered(register: () => void): Factory {
    let captured: Factory | undefined;
    (window as unknown as { Alpine: { data: (n: string, f: Factory) => void } }).Alpine = {
        data: (_name: string, f: Factory) => {
            captured = f;
        },
    };
    register();
    document.dispatchEvent(new Event('alpine:init'));
    if (!captured) throw new Error('field did not register');

    return captured;
}

const fields: Array<[string, Factory, unknown]> = [
    ['base', (config) => createBaseField(config) as unknown as NebulaFieldBase, '2'],
    ['checkbox', registered(registerCheckboxField), true],
    ['toggle', registered(registerToggleField), true],
    ['date', registered(registerDateField), '2026-09-30'],
    ['datetime', registered(registerDatetimeField), '2026-09-30T10:30'],
];

describe.each(fields)('%s field', (_type, make, value) => {
    it('posts while disabled when it carries Use Default', () => {
        const field = make({ fieldName: 'product[tax_class_id]', value, locale: 'en-US', postsWhileDisabled: true });
        field.disabled = true;

        expect(field.serialize().map((pair) => pair.name)).toEqual(['product[tax_class_id]']);
    });

    it('posts nothing while disabled otherwise', () => {
        const field = make({ fieldName: 'product[tax_class_id]', value, locale: 'en-US' });
        field.disabled = true;

        expect(field.serialize()).toEqual([]);
    });
});
