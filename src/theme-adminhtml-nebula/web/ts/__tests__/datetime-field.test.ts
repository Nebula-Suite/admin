import { beforeEach, describe, expect, it } from 'vitest';
import { registerDatetimeField } from '../fields/datetime';
import type { NebulaFieldBase, NebulaFieldConfig } from '../types';

type Factory = (config?: NebulaFieldConfig) => NebulaFieldBase;

function factory(): Factory {
    let captured: Factory | undefined;
    (window as unknown as { Alpine: { data: (n: string, f: Factory) => void } }).Alpine = {
        data: (_name: string, f: Factory) => {
            captured = f;
        },
    };
    registerDatetimeField();
    document.dispatchEvent(new Event('alpine:init'));

    if (!captured) {
        throw new Error('nebulaField_datetime did not register');
    }

    return captured;
}

describe('nebulaField_datetime serialize', () => {
    let make: Factory;

    beforeEach(() => {
        make = factory();
    });

    it('posts the medium date and time by default', () => {
        const field = make({ fieldName: 'send_at', value: '2026-09-30T10:30', locale: 'en-US' });

        expect(String(field.serialize()[0]?.value ?? '').replace(/\u202f/g, ' ')).toBe('Sep 30, 2026, 10:30:00 AM');
    });

    /**
     * An attribute's datetime default is read by Timezone::date(), which parses the locale's SHORT
     * date and time. The medium string fails that parse and falls back to a plain UTC read, moving the
     * default by the store's offset on every save. The year stays four digits, as the date field's does.
     */
    it('posts the numeric date with a four-digit year and a short time when asked', () => {
        const field = make({ fieldName: 'default_value_datetime', value: '2026-09-30T10:30', locale: 'en-US', postFormat: 'short' });

        expect(field.serialize()).toEqual([{ name: 'default_value_datetime', value: '9/30/2026, 10:30 AM' }]);
    });

    it('follows the admin locale in the short form', () => {
        const field = make({ fieldName: 'default_value_datetime', value: '2026-09-30T10:30', locale: 'de-DE', postFormat: 'short' });

        expect(field.serialize()).toEqual([{ name: 'default_value_datetime', value: '30.9.2026, 10:30' }]);
    });
});
