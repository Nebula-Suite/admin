/**
 * `nebulaInlineFormManager` — grid plus a dialog holding a server-rendered form.
 *
 * The system variable manager looks like the four `nebulaRecordManager` pages but is a
 * different shape, so it gets its own component rather than being bent into that one:
 *
 * - the form is rendered inline by the server on every request, not fetched as JSON, so
 *   there is nothing to inject or hydrate;
 * - saving is a real form.submit() (POST then redirect), not a fetch, because Magento's
 *   variable save controller answers with a redirect and flash messages;
 * - the same form serves create and edit, so "new" means blanking it rather than
 *   loading a different one;
 * - it has Save & Continue, which is the same submit with a `back` flag.
 *
 * What this replaces, beyond the hand-rolled `x-show` + `fixed inset-0` overlay: the old
 * inline copy bound validation with `require(['jquery', 'mage/mage'], …)`, which the
 * theme's no-jQuery/no-RequireJS rule forbids. Measured on the page before removing it:
 * `require` is a function (RequireJS core is present) but neither `jquery` nor
 * `mage/mage` ever resolves — the callback never ran and no errback fired either, so the
 * binding silently did nothing and the remote `validationUrl` uniqueness check it set up
 * has never run. Submit-time validation is window.Nebula.validateForm, and a duplicate
 * variable code is still rejected server-side on save, so what is lost is an inline
 * warning that was already dead, not a working check.
 */

import { serializeModels } from '../form';
import type { NebulaModelStore } from '../models';
import { createModal } from '../modal';
import type { ModalState } from '../types';

function modelStore(): NebulaModelStore | undefined {
    return window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
}

/**
 * The same shape as a snapshot, emptied — so restoring it clears every field
 * the form actually has, and only those. An array value stays an array.
 */
function blankSnapshot(snapshot: Record<string, unknown>): Record<string, unknown> {
    const blank: Record<string, unknown> = {};

    for (const [name, value] of Object.entries(snapshot)) {
        blank[name] = Array.isArray(value) ? [] : typeof value === 'boolean' ? false : '';
    }

    return blank;
}

export interface InlineFormManagerConfig {
    /** Whether the dialog should be open on load (deep link to new/edit). */
    open?: boolean;
    isEditing?: boolean;
    /** Where Back goes when this was reached as a deep link. */
    backUrl?: string;
    deleteUrl?: string;
    formKey?: string;
    /** The server-rendered form. */
    formSelector?: string;
    /** Fields blanked when the edit form is reused to create a record. */
    createBlankFields?: string[];
    labels?: {
        deleteTitle?: string;
        deleteMessage?: string;
        deleteConfirm?: string;
        deleteCancel?: string;
    };
}

export function createInlineFormManager(config: InlineFormManagerConfig = {}): InlineFormManagerState {
    const labels = config.labels ?? {};

    return Object.assign({}, createModal({ size: 'lg' }), {
        isEditing: !!config.isEditing,

        // The shared record panel binds all three. Only `submitting` does real
        // work here (this form posts natively rather than fetching, so there is
        // nothing to load and no error to report back), but the panel is one
        // template across every manager and a missing property is an Alpine
        // expression error, not a silently skipped binding.
        submitting: false,
        loading: false,
        errorMessage: '',

        /** Model values as they were loaded, for Reset. Empty on a core form. */
        _modelSnapshot: null,

        init(this: InlineFormManagerState): void {
            // After Alpine has walked the tree, so every field has registered.
            queueMicrotask(() => {
                const store = modelStore();
                const snapshot = store?.snapshotAll() ?? {};
                this._modelSnapshot = Object.keys(snapshot).length > 0 ? snapshot : null;
            });

            if (config.open) this.openModal();
        },

        formElement(this: InlineFormManagerState): HTMLFormElement | null {
            return document.querySelector<HTMLFormElement>(config.formSelector ?? '#edit_form');
        },

        /** Reuse the form for a new record: blank it, then open. */
        openForCreate(this: InlineFormManagerState): void {
            this.isEditing = false;
            const form = this.formElement();
            if (form) this.resetCreateForm(form);
            this.openModal();
        },

        /** On a deep link there is no listing behind the dialog, so Back navigates. */
        closeManager(this: InlineFormManagerState): void {
            if (config.isEditing) {
                window.location.href = config.backUrl ?? '';
                return;
            }
            this.closeModal();
        },

        resetForm(this: InlineFormManagerState): void {
            const form = this.formElement();
            if (!form) return;

            // A JSON-driven form has no `defaultValue` to reset to, so the
            // models are the record: put back what was loaded, or blank them
            // when this form is being reused to create.
            if (this._modelSnapshot) {
                const store = modelStore();
                store?.restoreAll(
                    this.isEditing ? this._modelSnapshot : blankSnapshot(this._modelSnapshot)
                );
                this.clearValidationState(form);
                return;
            }

            // Editing resets to the stored values; creating resets to empty.
            if (this.isEditing) {
                form.reset();
            } else {
                this.resetCreateForm(form);
            }

            this.syncFormControls(form);
            this.clearValidationState(form);
        },

        /**
         * form.reset() restores defaultValue, which on the edit form is the stored
         * record. Clear the defaults first so it resets to empty instead.
         */
        resetCreateForm(this: InlineFormManagerState, form: HTMLFormElement): void {
            if (this._modelSnapshot) {
                modelStore()?.restoreAll(blankSnapshot(this._modelSnapshot));
                this.clearValidationState(form);
                return;
            }

            (config.createBlankFields ?? []).forEach((name) => {
                const field = form.querySelector<HTMLInputElement>(`[name="${name}"]`);
                if (!field) return;
                field.defaultValue = '';
                field.value = '';
            });

            form.reset();
            this.syncFormControls(form);
            this.clearValidationState(form);
        },

        /** Alpine-driven fields track their own state, so tell them the DOM moved. */
        syncFormControls(this: InlineFormManagerState, form: HTMLFormElement): void {
            Array.from(form.elements).forEach((element) => {
                if (!(element as HTMLInputElement).name) return;
                element.dispatchEvent(new Event('input', { bubbles: true }));
                element.dispatchEvent(new Event('change', { bubbles: true }));
            });
        },

        clearValidationState(this: InlineFormManagerState, form: HTMLFormElement): void {
            form.querySelectorAll('.mage-error').forEach((el) => el.classList.remove('mage-error'));
            form.querySelectorAll('[generated=true], .admin__field-error').forEach((el) => el.remove());
        },

        /** `back` non-empty means Save & Continue: the controller returns to the form. */
        submitForm(this: InlineFormManagerState, back = ''): void {
            const form = this.formElement();
            if (!form) return;

            if (window.Nebula?.validateForm && !window.Nebula.validateForm(form)) return;

            const models = modelStore();
            if (models?.validateAll && !models.validateAll()) return;

            // A JSON-driven form carries no `name` attributes: its values live
            // in Alpine models and only reach the DOM as hidden inputs, which
            // form.ts writes on the form's own submit event. `form.submit()`
            // does not fire that event, so without this the POST is form_key
            // and nothing else — and a save controller that reads an empty
            // payload redirects away having written nothing, with no message.
            // Same defect record-manager.ts was fixed for.
            serializeModels(form);

            let backInput = form.querySelector<HTMLInputElement>('input[name="back"]');
            if (!backInput) {
                backInput = document.createElement('input');
                backInput.type = 'hidden';
                backInput.name = 'back';
                form.appendChild(backInput);
            }
            backInput.value = back;

            // A native submit does not disable the button, so a second click
            // posts the form twice and creates two records.
            this.submitting = true;

            window.Nebula?.showSaveLoader?.();
            form.submit();
        },

        async confirmDelete(this: InlineFormManagerState): Promise<void> {
            if (!config.deleteUrl) return;

            const ok = await (window.Nebula?.confirm?.({
                title: labels.deleteTitle ?? '',
                message: labels.deleteMessage ?? '',
                danger: true,
                ...(labels.deleteConfirm ? { confirmText: labels.deleteConfirm } : {}),
                ...(labels.deleteCancel ? { cancelText: labels.deleteCancel } : {}),
            }) ?? Promise.resolve(false));
            if (!ok) return;

            // Delete is POST-only, and the form on screen is the edit form, so
            // post a throwaway one rather than retargeting it.
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = config.deleteUrl;

            const key = document.createElement('input');
            key.type = 'hidden';
            key.name = 'form_key';
            key.value = config.formKey ?? '';
            form.appendChild(key);

            document.body.appendChild(form);
            form.submit();
        },
    }) as InlineFormManagerState;
}

export function registerInlineFormManager(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaInlineFormManager', (config: InlineFormManagerConfig = {}) =>
            createInlineFormManager(config),
        );
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}

/** Shape of the assembled component, for `this` typing inside the methods. */
interface InlineFormManagerState extends ModalState {
    isEditing: boolean;
    submitting: boolean;
    loading: boolean;
    errorMessage: string;
    /** Model values as loaded, or null when the form is core's rather than Nebula's. */
    _modelSnapshot: Record<string, unknown> | null;
    init(): void;
    formElement(): HTMLFormElement | null;
    openForCreate(): void;
    closeManager(): void;
    resetForm(): void;
    resetCreateForm(form: HTMLFormElement): void;
    syncFormControls(form: HTMLFormElement): void;
    clearValidationState(form: HTMLFormElement): void;
    submitForm(back?: string): void;
    confirmDelete(): Promise<void>;
}
