/**
 * nebulaField_checkbox — identical semantics to toggle, different UI.
 *
 * Posts `1` / `0` unless the field declares `trueValue` / `falseValue`. A stock
 * save controller decides what a checked box means and they do not all agree:
 * Synonyms\Save merges only when `mergeOnConflict` is the *string* `true`, and
 * would silently never merge against a `1`.
 */

import { createBaseField, isWithheld } from './base';
import type { NebulaFieldConfig, SerializedPair } from '../types';

export function registerCheckboxField(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaField_checkbox', (config: NebulaFieldConfig = {}) => {
            const base = createBaseField(config);
            const trueValue = typeof config.trueValue === 'string' ? config.trueValue : '1';
            const falseValue = typeof config.falseValue === 'string' ? config.falseValue : '0';

            return Object.assign(base, {
                value: Boolean(config.value),
                // Exposed so a `disabledWhen` rule elsewhere can speak in
                // stored values rather than in this field's boolean.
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
