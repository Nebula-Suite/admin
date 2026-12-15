/**
 * nebulaField_toggle — boolean switch. Serializes '1' / '0' so Magento
 * controllers see scalar values.
 *
 * `trueValue` / `falseValue` are the same escape hatch the checkbox has, and
 * they are not only about what a controller accepts — sometimes the stored
 * value runs the other way to the label. A bundle's `price_type` is 0 for
 * dynamic and 1 for fixed, and the attribute is labelled "Dynamic Price", so a
 * toggle showing the raw value reads backwards. Core solves it with a valueMap;
 * this is the same map.
 *
 * The pair is also exposed on the model, so a rule about this field's value
 * (see components/field-dependency.ts) can talk in stored values rather than
 * having to know that a toggle holds a boolean.
 */

import { createBaseField, isWithheld } from './base';
import type { NebulaFieldConfig, SerializedPair } from '../types';

export function registerToggleField(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaField_toggle', (config: NebulaFieldConfig = {}) => {
            const base = createBaseField(config);
            const trueValue = typeof config.trueValue === 'string' ? config.trueValue : '1';
            const falseValue = typeof config.falseValue === 'string' ? config.falseValue : '0';

            return Object.assign(base, {
                value: Boolean(config.value),
                trueValue,
                falseValue,
                serialize(this: { fieldName: string; disabled: boolean; postsWhileDisabled?: boolean; value: unknown }): SerializedPair[] {
                    if (!this.fieldName || isWithheld(this)) return [];
                    return [{ name: this.fieldName, value: this.value ? trueValue : falseValue }];
                },
            });
        });
    });
}
