/**
 * nebulaLoginAsCustomer — the Login as Customer rows on the customer edit page.
 *
 * WHY THIS EXISTS RATHER THAN CORE'S POPUP
 *
 * Core's control is a button on the `customer_form` UI component, which the
 * Nebula customer screen removes wholesale, and its confirmation popup is
 * RequireJS and `Magento_Ui/js/modal`. Rebuilding the button would have left
 * the page with two modal systems; this uses the same `<dialog>` the rest of
 * the screen uses, which is also what lets core's popup handle be removed
 * instead of left on the page with nothing able to call it.
 *
 * THE REFUSAL IS RENDERED, NOT DISCOVERED
 *
 * The server has already answered whether this customer can be assisted, so a
 * refusal is on screen before anything is clicked. What is left here is the
 * three things that genuinely need a round trip: minting the session, recording
 * consent, and reading the gate back afterwards.
 *
 * WHAT IT DOES NOT REIMPLEMENT
 *
 * The login itself is core's `loginascustomer/login/login`, which mints the
 * secret, resolves the store view and re-checks the gate behind its own ACL.
 * This posts to it and follows the `redirectUrl` it answers with.
 */

import { createModal } from '../modal';
import { t } from '../i18n';
import type { ModalState } from '../types';

interface StoreView {
    value: number;
    label: string;
}

interface LoginAsCustomerConfig {
    customerId: number;
    customerName: string;
    loginUrl: string;
    assistanceUrl: string;
    endSessionUrl: string;
    formKey: string;
    allowed: boolean;
    reason: string;
    assistanceAllowed: boolean;
    sessionActive: boolean;
    needsStoreChoice: boolean;
    storeViews: StoreView[];
}

interface LoginResponse {
    redirectUrl?: string;
    messages?: string[];
}

interface EndSessionResponse {
    success?: boolean;
    message?: string;
}

interface AssistanceResponse {
    success?: boolean;
    message?: string;
    allowed?: boolean;
    assistanceAllowed?: boolean;
    reason?: string;
}

interface LoginAsCustomerState extends ModalState {
    allowed: boolean;
    reason: string;
    assistanceAllowed: boolean;
    sessionActive: boolean;
    storeId: number | null;
    submitting: boolean;
    savingAssistance: boolean;
    error: string;
    readonly canStart: boolean;
    endingSession: boolean;
    start(): void;
    confirmAndStart(): Promise<void>;
    endSession(): Promise<void>;
    toggleAssistance(): Promise<void>;
}

/**
 * @param {LoginAsCustomerConfig} config Server-read state for this customer.
 * @returns {LoginAsCustomerState} The Alpine component.
 */
export function createLoginAsCustomer(config: LoginAsCustomerConfig): LoginAsCustomerState {
    const onlyStoreView = config.storeViews.length === 1 ? (config.storeViews[0]?.value ?? null) : null;

    const state: LoginAsCustomerState = {
        ...createModal({ size: 'md' }),

        allowed: config.allowed,
        reason: config.reason,
        assistanceAllowed: config.assistanceAllowed,
        sessionActive: config.sessionActive,
        storeId: config.needsStoreChoice ? null : onlyStoreView,
        submitting: false,
        savingAssistance: false,
        endingSession: false,
        error: '',

        get canStart(): boolean {
            if (!this.allowed || this.submitting) {
                return false;
            }

            return !config.needsStoreChoice || this.storeId !== null;
        },

        start(this: LoginAsCustomerState): void {
            this.error = '';
            this.openModal();
        },

        async confirmAndStart(this: LoginAsCustomerState): Promise<void> {
            if (!this.canStart) {
                return;
            }

            this.submitting = true;
            this.error = '';

            // Opened NOW, empty, while the click is still what the browser counts as a
            // user gesture. A window.open() after the await below is blocked and returns
            // null — measured in Chrome on 2026-09-09, with no console message and no
            // exception, so the session was minted server-side and the tab simply never
            // appeared. `noopener` is left off deliberately: with it window.open always
            // returns null, which is the same silence by another route, and the handle is
            // what this needs to point the tab somewhere once the answer arrives.
            const tab = window.open('', '_blank');

            const body = new FormData();
            body.append('form_key', config.formKey);
            body.append('customer_id', String(config.customerId));

            if (this.storeId !== null) {
                body.append('store_id', String(this.storeId));
            }

            try {
                const response = await fetch(config.loginUrl, {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });

                if (!response.ok) {
                    // A 403 from core's own ACL and a 302 to the login screen
                    // both answer HTML. Parsing that as JSON throws something
                    // that says nothing, so report the status instead.
                    tab?.close();
                    this.error = t('The server refused the request (%1).', response.status);
                    return;
                }

                const result = (await response.json()) as LoginResponse;

                if (!result.redirectUrl) {
                    // Core answers its refusals in this same payload rather than
                    // with a status code, so an ok response is not yet a yes.
                    tab?.close();
                    this.error = result.messages?.join(' ') ?? t('The session could not be started.');
                    return;
                }

                if (!tab) {
                    // The secret core just minted lives ten seconds and then expires
                    // on its own, so refusing here costs nothing. Navigating this tab
                    // instead would take the administrator off a customer form that
                    // may have unsaved edits in it.
                    this.error = t('Your browser blocked the new tab. Allow pop-ups for this site and try again.');
                    return;
                }

                this.closeModal();
                this.sessionActive = true;
                tab.location.replace(result.redirectUrl);
            } catch (error) {
                tab?.close();
                this.error = t('The session could not be started.');
            } finally {
                this.submitting = false;
            }
        },

        async endSession(this: LoginAsCustomerState): Promise<void> {
            if (this.endingSession) {
                return;
            }

            this.endingSession = true;

            const body = new FormData();
            body.append('form_key', config.formKey);
            body.append('customer_id', String(config.customerId));

            try {
                const response = await fetch(config.endSessionUrl, {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });

                if (!response.ok) {
                    window.nebulaToast?.('error', t('The server refused the request (%1).', response.status));
                    return;
                }

                const result = (await response.json()) as EndSessionResponse;

                if (!result.success) {
                    window.nebulaToast?.('error', result.message ?? t('The session could not be ended.'));
                    return;
                }

                this.sessionActive = false;
                window.nebulaToast?.('success', result.message ?? t('The customer session has ended.'));
            } catch (error) {
                window.nebulaToast?.('error', t('The session could not be ended.'));
            } finally {
                this.endingSession = false;
            }
        },

        async toggleAssistance(this: LoginAsCustomerState): Promise<void> {
            if (this.savingAssistance) {
                return;
            }

            this.savingAssistance = true;
            const next = !this.assistanceAllowed;

            const body = new FormData();
            body.append('form_key', config.formKey);
            body.append('customer_id', String(config.customerId));
            body.append('allowed', next ? '1' : '0');

            try {
                const response = await fetch(config.assistanceUrl, {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });

                if (!response.ok) {
                    window.nebulaToast?.('error', t('The server refused the request (%1).', response.status));
                    return;
                }

                const result = (await response.json()) as AssistanceResponse;

                if (!result.success) {
                    window.nebulaToast?.('error', result.message ?? t('The preference could not be saved.'));
                    return;
                }

                // The server re-read the whole gate, so this is the answer the
                // login controller would give, not an assumption that one write
                // was the only thing standing in the way.
                this.assistanceAllowed = result.assistanceAllowed ?? next;
                this.allowed = result.allowed ?? false;
                this.reason = result.reason ?? '';
                window.nebulaToast?.('success', result.message ?? t('Saved.'));
            } catch (error) {
                window.nebulaToast?.('error', t('The preference could not be saved.'));
            } finally {
                this.savingAssistance = false;
            }
        },
    };

    return state;
}

function register(): void {
    window.Alpine.data('nebulaLoginAsCustomer', (config: LoginAsCustomerConfig) =>
        createLoginAsCustomer(config),
    );
}

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
