/**
 * nebulaField base — shared factory for every `nebulaField_<type>` Alpine
 * component. Owns the model-layer contract: register on init, serialize
 * on demand, unregister on destroy.
 *
 * All validation delegates to Nebula.validateField / Nebula.validateForm
 * from validate.ts. This file ships zero validation rules.
 */

import type { NebulaModelStore } from '../models';
import { followMask } from './mask';
import type { NebulaFieldBase, NebulaFieldConfig, SerializedPair } from '../types';

interface BaseState extends NebulaFieldBase {
    $el?: HTMLElement;
}


/** The visible label of the row a control sits in, for validation messages. */
function labelFromRow(root: HTMLElement): string {
    const row = root.closest('.nebula-form-row, .nebula-config-field, tr') ?? root.parentElement;
    const text = row?.querySelector('label')?.textContent?.replace(/\s+/g, ' ').trim() ?? '';

    return text.replace(/\s*\*$/, '').trim() || 'This field';
}

/**
 * The first element matching `selector` that belongs to this component rather than to a component nested
 * inside it. "Use Default Value" wraps the field it speaks for, so its element contains another field's
 * control, which it must not validate as its own.
 *
 * @param root The component's own element.
 * @param selector What to look for.
 * @returns The component's own match, or null.
 */
function ownElement<T extends HTMLElement>(root: HTMLElement, selector: string): T | null {
    for (const candidate of root.querySelectorAll<T>(selector)) {
        if (candidate.closest('[x-data]') === root || !root.hasAttribute('x-data')) return candidate;
    }

    return null;
}

/**
 * Whether a field is left out of the submission.
 *
 * A disabled field posts nothing, unless it carries "Use Default Value" at store view: core applies
 * `use_default[<code>]` only to an attribute present in the POST, and its own form posts disabled fields
 * (Siteation/Nebula-Admin#408).
 *
 * @param field The field model.
 * @returns True when the field posts nothing.
 */
export function isWithheld(field: { disabled: boolean; postsWhileDisabled?: boolean }): boolean {
    return field.disabled && !field.postsWhileDisabled;
}

export function createBaseField(config: NebulaFieldConfig = {}): BaseState {
    return {
        value: config.value !== undefined ? config.value : config.default !== undefined ? config.default : '',
        fieldName: config.fieldName ?? '',
        disabled: !!config.disabled,
        postsWhileDisabled: !!config.postsWhileDisabled,
        required: !!config.required,
        validation: config.validation ?? {},
        error: null,
        _modelKey: null,

        init(this: BaseState): void {
            if (this.fieldName) {
                this._modelKey = 'field:' + this.fieldName;
                const store = window.Alpine.store('nebulaModels') as NebulaModelStore | undefined;
                if (store) store.register(this._modelKey, this);
            }
            // Sent only on a new record, where core's form fills the field from others (`catalog/fields_masks`).
            if (typeof config.mask === 'string' && config.mask !== '') {
                followMask(this, config.mask, config.maskRefillsWhenCleared === true);
            }
        },

        destroy(this: BaseState): void {
            if (this._modelKey) {
                const store = window.Alpine.store('nebulaModels') as NebulaModelStore | undefined;
                if (store) store.unregister(this._modelKey);
            }
        },

        serialize(this: BaseState): SerializedPair[] {
            if (!this.fieldName || isWithheld(this)) return [];
            const raw = this.value;
            const value =
                raw === null || raw === undefined
                    ? ''
                    : typeof raw === 'string' || typeof raw === 'number' || typeof raw === 'boolean'
                        ? raw
                        : String(raw);
            return [{ name: this.fieldName, value }];
        },

        validate(this: BaseState): boolean {
            // A disabled field is not part of the submission — `serialize()`
            // returns nothing for it — so validating it asks the admin to fill
            // in a value that will never be sent.
            //
            // This is not theoretical: a dynamically-priced bundle disables
            // Price through `disabledWhen`, and Price is a required attribute.
            // Required-and-empty-and-disabled made `validateAll()` return false
            // on every save, and because the field is disabled there was no
            // error to see and nothing to type into — the product simply could
            // not be saved, with no message anywhere. See OPEN-WAVES D28.
            if (this.disabled) return true;

            const root = this.$el;
            if (!root || !window.Nebula) return true;

            // Preferred path: the partial wrote `data-validate`, so the shared
            // validator owns the rules and the inline message.
            const marked = ownElement<HTMLElement>(root, '[data-validate]');
            if (marked && typeof window.Nebula.validateField === 'function') {
                return window.Nebula.validateField(marked);
            }

            // Fallback: the field declared `validation` in its JSON but its
            // partial does not write the attribute — only text and number do.
            // Without this, a rule on a textarea, select, date or multiselect
            // is silently inert, which is the same "declared but never run"
            // trap the config page had.
            const rules = this.validation;
            if (!rules || Object.keys(rules).length === 0) return true;

            if (typeof window.Nebula.validateValue !== 'function') return true;
            // A multiselect's value is a list no single control holds. Its inputs are search boxes, nested in
            // its UI component in list mode and possibly hidden in tree mode, where a message would never show.
            const target = Array.isArray(this.value)
                ? root
                : ownElement<HTMLElement>(root, 'input, select, textarea') ?? root;

            // The rules rarely carry a label, and "Field must be at most 1000
            // characters" helps nobody on a form with thirty of them. The row's
            // own label is right there.
            const labelled = rules.label
                ? rules
                : { ...rules, label: labelFromRow(root) };

            const message = window.Nebula.validateValue(this.value, labelled);
            if (message) {
                window.Nebula.setFieldError?.(target, message);
                return false;
            }

            window.Nebula.clearFieldError?.(target);
            return true;
        },
    };
}

/**
 * Install the base factory on `window.NebulaField`. Idempotent.
 */
export function installBaseField(): void {
    window.NebulaField = window.NebulaField ?? {
        base: (config?: NebulaFieldConfig) => createBaseField(config ?? {}),
    };
}
