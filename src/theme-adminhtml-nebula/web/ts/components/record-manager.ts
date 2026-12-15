/**
 * `nebulaRecordManager` — the shared "grid plus record form" manager.
 *
 * Four admin pages are the same page: tax rate, tax rule, review rating and checkout
 * agreement. Each shows a NebulaGrid and opens new/edit by fetching the form as JSON
 * and injecting its HTML. Each had its own ~200 line copy of this component inlined in
 * a .phtml, and each hand-rolled an overlay with `x-show` + `fixed inset-0` + transition
 * classes.
 *
 * The form is no longer an overlay at all: it is an inline panel that takes the page
 * over while the grid hides (templates/record/panel.phtml), because these are settings
 * forms rather than small edits. `modalOpen` still drives it, and the modal mixin is
 * still mixed in, but with no `x-ref="nebulaModal"` in the markup its showModal/close
 * calls no-op by design.
 *
 * One component, four consumers; the differences are all config (form selector, labels,
 * which core route to rewrite, what to strip from the fetched HTML).
 *
 * The system variable manager looks like a fifth but is not one: its form is rendered
 * inline by the server and saved with a real form.submit(). It has its own component.
 *
 * Two defects that were duplicated across these copies and are fixed here once:
 *
 * 1. Injected form HTML was never handed to Alpine. renderFormHtml re-ran the
 *    fetched <script> tags but nothing called Alpine.initTree, so any Alpine-driven
 *    field inside the modal stayed inert: a searchable multiselect fell back to a
 *    native <select> and a wysiwyg field to a plain <textarea>. That was recorded in
 *    OPEN-WAVES §E as needing initTree *plus* a separate Quill re-scan; on inspection
 *    the Nebula editor is itself an Alpine component (`nebulaField_quill`), so
 *    initTree is the whole fix. The separate scan in that note refers to
 *    quill-adapter.js, which bridges Magento's legacy WYSIWYG API, not this field.
 * 2. Delete used a raw `window.confirm(t('Are you sure you want to do this?'))` — a
 *    browser dialog with a generic message, next to a themed modal. It now uses
 *    window.Nebula.confirm with real copy.
 * 3. Saving a JSON-driven form posted nothing but the form key. Those forms carry no
 *    `name` attributes — values live in Alpine models and reach the DOM only when
 *    serialized into hidden inputs, which form.ts does on the form's own submit event.
 *    Submitting with fetch bypasses that event, so every field arrived empty. submitForm
 *    now serializes explicitly. Measured on the tax rule form: 2 posted keys before, 9
 *    after.
 */

import { serializeModels } from '../form';
import { createModal } from '../modal';
import type { NebulaModelStore } from '../models';
import type { ConfirmOptions, ModalState } from '../types';
import { t } from '../i18n';

export interface RecordManagerConfig {
    /** Whether the modal should be open on load (deep link to new/edit). */
    open?: boolean;
    isEditing?: boolean;
    /** Close should navigate back to the listing rather than just hide. */
    redirectOnClose?: boolean;
    indexUrl?: string;
    newUrl?: string;
    loadUrl?: string;
    deleteUrl?: string;
    /** Path prefix that marks a link as "belongs to this manager". */
    routeBasePath?: string;
    /**
     * Path prefix of the *core* Magento route this manager replaces. Grids and
     * buttons rendered by core still point at it, so those links are rewritten
     * onto the Nebula route rather than followed.
     */
    legacyRouteBasePath?: string;
    /** Nebula edit URL with an `__ID__` placeholder, used for that rewrite. */
    editUrlTemplate?: string;
    title?: string;
    description?: string;
    /** CSS selector for the form inside the fetched HTML, e.g. '#rate-form'. */
    formSelector?: string;
    /**
     * Selectors removed from the fetched HTML before it goes live — the form
     * ships its own actions bar, which the modal already provides.
     */
    stripSelectors?: string[];
    /** User-facing strings; the caller owns translation. */
    labels?: {
        loadError?: string;
        saveError?: string;
        deleteError?: string;
        deleteTitle?: string;
        deleteMessage?: string;
        deleteConfirm?: string;
        deleteCancel?: string;
    };
}

interface JsonPayload {
    success?: boolean;
    message?: string;
    redirectUrl?: string;
    html?: string;
    title?: string;
    description?: string;
    loadUrl?: string;
    deleteUrl?: string;
    isEditing?: boolean;
}

const AJAX_HEADERS = { 'X-Requested-With': 'XMLHttpRequest' };

/**
 * Build the manager state. Exported separately from the Alpine registration so the
 * behaviour is unit-testable without booting Alpine, matching createConfirmStore and
 * the other factories in this codebase.
 */
export function createRecordManager(config: RecordManagerConfig = {}): RecordManagerState {
    const labels = config.labels ?? {};
    const modal = createModal({ size: 'xl' });

    return Object.assign({}, modal, {
        isEditing: !!config.isEditing,
        redirectOnClose: !!config.redirectOnClose,
        loading: false,
        submitting: false,
        errorMessage: '',
        modalTitle: config.title ?? '',
        modalDescription: config.description ?? '',
        currentLoadUrl: config.loadUrl ?? '',
        currentDeleteUrl: config.deleteUrl ?? '',

        init(this: RecordManagerState): void {
            // A deep link to new/edit renders with the modal already open, so
            // the dialog has to be shown and the server-rendered form hydrated.
            if (config.open) {
                this.openModal();
                this.$nextTick?.(() => this.hydrateForm());
            }
        },

        /**
         * The grid's new/edit links are plain hrefs. Rather than teach the grid
         * about this modal, intercept clicks that land on a URL belonging to
         * this manager and open them in place.
         */
        handleTriggerClick(this: RecordManagerState, event: MouseEvent): void {
            const triggerUrl = this.triggerUrl(event);
            if (!triggerUrl) return;

            const target = this.mapToModalUrl(triggerUrl);
            if (!target) return;

            event.preventDefault();
            event.stopPropagation();
            void this.openFromUrl(target);
        },

        /**
         * Where the click wanted to go. Three ways a grid expresses that: an
         * anchor, a whole row carrying `data-row-url` (see legacy-row-nav.ts),
         * or a core button whose only clue is `onclick="setLocation('…')"`.
         */
        triggerUrl(this: RecordManagerState, event: MouseEvent): string {
            const target = event.target as HTMLElement | null;

            const anchor = target?.closest<HTMLAnchorElement>('a[href]');
            if (anchor?.href) return anchor.href;

            const row = target?.closest<HTMLElement>('[data-row-url]');
            if (row?.dataset.rowUrl && !target?.closest('a, button, input, select, textarea, label')) {
                return row.dataset.rowUrl;
            }

            const handler = target?.closest('[onclick*="setLocation"]')?.getAttribute('onclick') ?? '';

            return /setLocation\(['"]([^'"]+)['"]\)/.exec(handler)?.[1] ?? '';
        },

        /**
         * Resolve a clicked URL to the URL this modal should fetch, or '' to let
         * the click proceed as a normal navigation.
         */
        mapToModalUrl(this: RecordManagerState, url: string): string {
            const parsed = new URL(url, window.location.origin);
            const startsWith = (base: string): boolean => !!base && parsed.pathname.indexOf(base) === 0;

            // Already a Nebula URL: take it as-is when it is a form route.
            if (startsWith(config.routeBasePath ?? '')) {
                return /\/(new|edit)(\/|$)/.test(parsed.pathname) ? parsed.toString() : '';
            }

            // A leftover core URL: rewrite onto the Nebula equivalent.
            if (startsWith(config.legacyRouteBasePath ?? '')) {
                if (/\/new(\/|$)/.test(parsed.pathname)) return config.newUrl ?? '';

                if (/\/edit(\/|$)/.test(parsed.pathname)) {
                    // Core writes the id either as a query param or as a path segment.
                    const id = parsed.searchParams.get('id') || (/\/id\/(\d+)/.exec(parsed.pathname)?.[1] ?? '');

                    return id ? (config.editUrlTemplate ?? '').replace('__ID__', id) : '';
                }
            }

            return '';
        },

        async openFromUrl(this: RecordManagerState, url: string): Promise<void> {
            this.loading = true;
            this.errorMessage = '';
            this.openModal();

            try {
                const response = await fetch(url, { headers: AJAX_HEADERS });
                const payload = (await response.json()) as JsonPayload;

                if (!payload.success) {
                    if (payload.redirectUrl) {
                        window.location.href = payload.redirectUrl;
                        return;
                    }
                    throw new Error(payload.message || labels.loadError);
                }

                this.applyPayload(payload);
            } catch (error) {
                this.errorMessage = (error as Error).message || labels.loadError || '';
            } finally {
                this.loading = false;
            }
        },

        applyPayload(this: RecordManagerState, payload: JsonPayload): void {
            this.isEditing = !!payload.isEditing;
            this.modalTitle = payload.title ?? '';
            this.modalDescription = payload.description ?? '';
            this.currentLoadUrl = payload.loadUrl || (config.newUrl ?? '');
            this.currentDeleteUrl = payload.deleteUrl ?? '';

            const container = this.$refs?.formContainer;
            if (container) container.innerHTML = payload.html ?? '';
            this.$nextTick?.(() => this.hydrateForm());
        },

        /**
         * Make injected HTML live. Order matters: strip what the modal replaces,
         * re-run the fetched scripts (they may define what Alpine then
         * initialises), then hand the container to Alpine so every x-data inside
         * it boots.
         */
        hydrateForm(this: RecordManagerState): void {
            const container = this.$refs?.formContainer;
            if (!container) return;

            (config.stripSelectors ?? []).forEach((selector) => {
                container.querySelectorAll(selector).forEach((element) => element.remove());
            });

            // innerHTML does not execute <script>, so swap each for a fresh
            // node, which does.
            container.querySelectorAll('script').forEach((oldScript) => {
                const newScript = document.createElement('script');
                Array.from(oldScript.attributes).forEach((attr) =>
                    newScript.setAttribute(attr.name, attr.value),
                );
                newScript.textContent = oldScript.textContent;
                oldScript.parentNode?.replaceChild(newScript, oldScript);
            });

            window.Alpine?.initTree?.(container);
        },

        /** Close, or leave for the listing when this was a deep link. */
        closeManager(this: RecordManagerState): void {
            if (this.redirectOnClose) {
                window.location.href = config.indexUrl ?? '';
                return;
            }
            this.errorMessage = '';
            this.closeModal();
        },

        resetForm(this: RecordManagerState): void {
            if (this.currentLoadUrl) void this.openFromUrl(this.currentLoadUrl);
        },

        formElement(this: RecordManagerState): HTMLFormElement | null {
            const selector = config.formSelector ?? 'form';
            return this.$refs?.formContainer?.querySelector<HTMLFormElement>(selector) ?? null;
        },

        async submitForm(this: RecordManagerState): Promise<void> {
            const form = this.formElement();
            if (!form) return;

            if (window.Nebula?.validateForm && !window.Nebula.validateForm(form)) return;

            const models = window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
            if (models?.validateAll && !models.validateAll()) return;

            // A JSON-driven form carries no `name` attributes: its values live in
            // Alpine models and only reach the DOM when they are serialized into
            // hidden inputs. form.ts does that on the form's own submit event,
            // which fetch bypasses, so it has to happen here — otherwise the
            // POST is just form_key and every field saves empty.
            serializeModels(form);

            this.submitting = true;
            this.errorMessage = '';

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: AJAX_HEADERS,
                    body: new URLSearchParams(new FormData(form) as unknown as string[][]),
                });
                const payload = (await response.json()) as JsonPayload;

                if (payload.success) {
                    window.location.href = payload.redirectUrl || (config.indexUrl ?? '');
                    return;
                }

                this.errorMessage = payload.message || labels.saveError || '';
                // A validation failure comes back with re-rendered HTML holding
                // the field-level errors, so show it rather than only the banner.
                if (payload.html) this.applyPayload(payload);
            } catch (error) {
                this.errorMessage = (error as Error).message || labels.saveError || '';
            } finally {
                this.submitting = false;
            }
        },

        async confirmDelete(this: RecordManagerState): Promise<void> {
            if (!this.isEditing || !this.currentDeleteUrl) return;

            // Build the options without the optional keys when unset:
            // exactOptionalPropertyTypes rejects an explicit undefined.
            const confirmOptions: ConfirmOptions = {
                title: labels.deleteTitle ?? '',
                message: labels.deleteMessage ?? '',
                danger: true,
                ...(labels.deleteConfirm ? { confirmText: labels.deleteConfirm } : {}),
                ...(labels.deleteCancel ? { cancelText: labels.deleteCancel } : {}),
            };
            const ok = await (window.Nebula?.confirm?.(confirmOptions) ?? Promise.resolve(false));
            if (!ok) return;

            // The delete endpoint still validates the form key, and the only
            // one on the page is inside the injected form.
            const form = this.formElement();
            const formKey = form?.querySelector<HTMLInputElement>('[name="form_key"]')?.value ?? '';
            const body = new URLSearchParams();
            if (formKey) body.set('form_key', formKey);

            this.errorMessage = '';
            this.submitting = true;

            try {
                const response = await fetch(this.currentDeleteUrl, {
                    method: 'POST',
                    headers: AJAX_HEADERS,
                    body,
                });
                const payload = (await response.json()) as JsonPayload;
                if (!payload.success) {
                    throw new Error(payload.message || labels.deleteError);
                }
                window.location.href = payload.redirectUrl || (config.indexUrl ?? '');
            } catch (error) {
                this.errorMessage = (error as Error).message || labels.deleteError || '';
            } finally {
                this.submitting = false;
            }
        },
    }) as RecordManagerState;
}

export function registerRecordManager(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaRecordManager', (config: RecordManagerConfig = {}) =>
            createRecordManager(config),
        );
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}

/** Shape of the assembled component, for `this` typing inside the methods. */
interface RecordManagerState extends ModalState {
    isEditing: boolean;
    redirectOnClose: boolean;
    loading: boolean;
    submitting: boolean;
    errorMessage: string;
    modalTitle: string;
    modalDescription: string;
    currentLoadUrl: string;
    currentDeleteUrl: string;
    handleTriggerClick(event: MouseEvent): void;
    triggerUrl(event: MouseEvent): string;
    mapToModalUrl(url: string): string;
    openFromUrl(url: string): Promise<void>;
    applyPayload(payload: JsonPayload): void;
    hydrateForm(): void;
    closeManager(): void;
    resetForm(): void;
    formElement(): HTMLFormElement | null;
    submitForm(): Promise<void>;
    confirmDelete(): Promise<void>;
}
