/**
 * The field-type registry, TS side.
 *
 * Every field type Nebula ships registers one Alpine component, and `nebula-core.ts` used to carry
 * both halves of that inline: fifteen imports at the top and fifteen calls two hundred lines below,
 * with nothing tying a given import to its call. Adding a field meant two edits to the bootstrap
 * file, and forgetting the second was silent — the import kept the build green while the component
 * was never registered, so the field rendered as an inert element.
 *
 * Here they are one list. Adding a field type is one line, next to its own import, and the pairing
 * cannot come apart because there is only one place to put it.
 *
 * This is the TS counterpart of `RendererPool::$fieldRenderers`: the PHP side decides which template
 * a type renders, this side decides which Alpine component drives it. A module outside this package
 * ships its own bundle and calls `Alpine.data()` itself, exactly as the Pro packages
 * already do — it does not edit this file. What this fixes is the free package's own list
 * being a hand-maintained pair of lists rather than a registry.
 */
import { installBaseField } from './base';
import { registerCheckboxField } from './checkbox';
import { registerColorField } from './color';
import { registerColumnComponents } from './column';
import { registerDateField } from './date';
import { registerDatetimeField } from './datetime';
import { registerHiddenField } from './hidden';
import { registerImageField } from './image';
import { registerLayoutComponent } from './layout';
import { registerMultiselectField } from './multiselect';
import { registerNumberField } from './number';
import { registerSelectField } from './select';
import { registerStoreScopeField } from './store-scope';
import { registerTextField } from './text';
import { registerTextareaField } from './textarea';
import { registerToggleField } from './toggle';

/**
 * Registrations that run on `alpine:init`, in declaration order.
 *
 * `installBaseField` is deliberately NOT here: it is an installer with a `window.*` side effect that
 * must run before Alpine hooks up, not an `Alpine.data()` registration, so it keeps its own call
 * site in the installer block of `nebula-core.ts`.
 */
export const FIELD_REGISTRATIONS: ReadonlyArray<() => void> = [
    registerTextField,
    registerTextareaField,
    registerSelectField,
    registerMultiselectField,
    registerStoreScopeField,
    registerToggleField,
    registerCheckboxField,
    registerNumberField,
    registerDateField,
    registerDatetimeField,
    registerColorField,
    registerHiddenField,
    registerImageField,
    registerColumnComponents,
    registerLayoutComponent,
];

/** Register every field type Nebula ships. */
export function registerAllFields(): void {
    for (const register of FIELD_REGISTRATIONS) {
        register();
    }
}

export { installBaseField };
