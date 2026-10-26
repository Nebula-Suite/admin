/**
 * `nebulaFieldDependency` — one field's `disabled` driven by another's value.
 *
 * Declared in form JSON as `disabledWhen` on the dependent field, and rendered
 * by the shared field row, so it works for every field type rather than the one
 * it was first needed for.
 *
 * First consumer: a bundle product's Price. Core keeps the field on the form and
 * disables it while Dynamic Price is on, because a dynamic bundle takes its
 * price from its selections — the same rule, and the same "disabled, not
 * hidden", so the admin can see what would be editable if they switched.
 *
 * The rule is re-evaluated reactively rather than once at render: on a new
 * product the admin can still toggle the source field, and the dependent one
 * has to follow without a round trip.
 */

import type { NebulaModelStore } from '../models';

export interface FieldDependencyConfig {
    /** Submit name of the field being driven, e.g. `product[price]`. */
    target?: string;
    /** Submit name of the field it depends on, e.g. `product[price_type]`. */
    field?: string;
    /** Value of the source field that disables the target. */
    equals?: string;
    /** Values of the source field that enable the target; any other value disables it. */
    notIn?: string[];
    /** Hide the whole row while the target is disabled, for a field that only exists for some values. */
    hide?: boolean;
}

interface FieldDependencyState {
    $el?: HTMLElement;
    init(): void;
}

/**
 * The rule is written against what the field *stores*, not what its control
 * holds — a toggle holds a boolean, and the value behind it may be inverted
 * (a bundle's `price_type` is 0 for dynamic). Reading `serialize()` would be
 * the obvious way to ask, but a disabled field serializes to nothing, and
 * `price_type` is disabled on every existing product, which is exactly where
 * the rule has to work. So the boolean is mapped through the pair the field
 * declares.
 */
function storedValue(model: { value?: unknown; trueValue?: unknown; falseValue?: unknown }): string {
    const value = model.value;

    if (typeof value === 'boolean') {
        const mapped = value ? model.trueValue : model.falseValue;
        return String(mapped ?? (value ? '1' : '0'));
    }

    return String(value ?? '');
}

export function createFieldDependency(config: FieldDependencyConfig = {}): FieldDependencyState {
    return {
        init(this: FieldDependencyState): void {
            const row = this.$el;
            const target = config.target ?? '';
            const source = config.field ?? '';
            if (target === '' || source === '') return;

            // Alpine.effect re-runs when anything it read changes — including
            // the store's model map, so a field that registers after this
            // component still connects, without any ordering assumption.
            window.Alpine?.effect?.(() => {
                const store = window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
                const sourceModel = store?.get('field:' + source);
                const targetModel = store?.get('field:' + target);
                if (!sourceModel || !targetModel) return;

                const value = storedValue(sourceModel);
                const disabled = Array.isArray(config.notIn)
                    ? !config.notIn.map(String).includes(value)
                    : value === String(config.equals ?? '');
                (targetModel as unknown as { disabled: boolean }).disabled = disabled;
                if (config.hide && row) row.hidden = disabled;
            });
        },
    };
}

export function registerFieldDependency(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaFieldDependency', (config: FieldDependencyConfig = {}) =>
            createFieldDependency(config));
    });
}
