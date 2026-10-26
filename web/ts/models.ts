/**
 * Nebula Form Models — Alpine.js model registry for form serialization.
 *
 * Every field and section component auto-registers on init().
 * On form submit, serializeAll() collects data from all models
 * and injects hidden inputs — templates have zero hidden inputs.
 */

import type { NebulaModel, SerializedPair } from './types';

export interface NebulaModelStore {
    _models: Record<string, NebulaModel>;
    _counter: number;
    register(name: string, model: NebulaModel): void;
    unregister(name: string): void;
    nextId(): string;
    get(name: string): NebulaModel | null;
    validateAll(): boolean;
    serializeAll(form: HTMLFormElement): void;
    snapshotAll(): Record<string, unknown>;
    restoreAll(snapshot: Record<string, unknown>): void;
    debug(): Record<string, SerializedPair[]>;
}

/**
 * A model's value may be an array (multiselect) or an object (composite), and a
 * snapshot has to survive the model mutating afterwards — so it is copied, not
 * referenced. Primitives fall through untouched.
 */
function cloneValue(value: unknown): unknown {
    if (Array.isArray(value)) return value.map((entry) => cloneValue(entry));
    if (value !== null && typeof value === 'object') {
        const copy: Record<string, unknown> = {};
        for (const [key, entry] of Object.entries(value as Record<string, unknown>)) {
            copy[key] = cloneValue(entry);
        }
        return copy;
    }
    return value;
}

export function createModelStore(): NebulaModelStore {
    return {
        _models: {},
        _counter: 0,

        register(name: string, model: NebulaModel): void {
            this._models[name] = model;
        },

        unregister(name: string): void {
            delete this._models[name];
        },

        nextId(): string {
            return '__model_' + String(++this._counter);
        },

        get(name: string): NebulaModel | null {
            return this._models[name] ?? null;
        },

        validateAll(): boolean {
            let valid = true;
            for (const model of Object.values(this._models)) {
                if (typeof model.validate === 'function' && !model.validate()) {
                    valid = false;
                }
            }
            return valid;
        },

        serializeAll(form: HTMLFormElement): void {
            // Remove previously injected model inputs.
            form.querySelectorAll('[data-nebula-model]').forEach((el) => el.remove());

            for (const [name, model] of Object.entries(this._models)) {
                if (typeof model.serialize !== 'function') continue;

                const pairs = model.serialize();
                if (!Array.isArray(pairs)) continue;

                for (const pair of pairs) {
                    if (pair.name === undefined || pair.name === null) continue;
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = pair.name;
                    input.value =
                        pair.value !== undefined && pair.value !== null ? String(pair.value) : '';
                    input.setAttribute('data-nebula-model', name);
                    form.appendChild(input);
                }
            }
        },

        /**
         * Reset for a JSON-driven form.
         *
         * `form.reset()` restores each control's `defaultValue`, and a Nebula
         * field has none: its markup carries no `value=` attribute, because
         * Alpine writes the value in from the model. So a native reset blanks
         * the record on screen instead of restoring it, and writing the old
         * text back into the control does not help either — assigning `.value`
         * fires no event, so the model never learns and `x-model` never paints.
         *
         * Resetting the models is what actually works: the assignment is
         * reactive, so every bound control repaints itself, whatever type it is.
         */
        snapshotAll(): Record<string, unknown> {
            const snapshot: Record<string, unknown> = {};

            for (const [name, model] of Object.entries(this._models)) {
                if (!('value' in model)) continue;
                snapshot[name] = cloneValue((model as unknown as { value: unknown }).value);
            }

            return snapshot;
        },

        restoreAll(snapshot: Record<string, unknown>): void {
            for (const [name, value] of Object.entries(snapshot)) {
                const model = this._models[name];
                if (!model || !('value' in model)) continue;
                (model as unknown as { value: unknown }).value = cloneValue(value);
            }
        },

        debug(): Record<string, SerializedPair[]> {
            const result: Record<string, SerializedPair[]> = {};
            for (const [name, model] of Object.entries(this._models)) {
                if (typeof model.serialize === 'function') {
                    result[name] = model.serialize();
                }
            }
            return result;
        },
    };
}

/**
 * Register the Alpine store on `alpine:init`. Idempotent.
 */
export function registerModelStore(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.store('nebulaModels', createModelStore());
    });
}
