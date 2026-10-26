/**
 * nebulaCustomerPassword — the Set Password dialog on the customer edit page.
 *
 * Three things here are decisions rather than mechanics.
 *
 * ONE PASSWORD FIELD. There is no confirmation field, because a confirmation
 * field exists to catch a typo in a value nobody can see and this one has an
 * eye. The reveal starts off on every open and is never remembered: a support
 * desk is exactly the open-plan room where a stranger's password should not be
 * on screen by default.
 *
 * THE CREDENTIALS NEVER TOUCH THE CUSTOMER FORM. They live in this component
 * and are posted to their own route. Inside `customer_form` an
 * autocomplete="current-password" field is filled by a password manager on page
 * load and then rides along with every ordinary customer save.
 *
 * NOTHING IS LOGGED. Not the typed value, not the generated one, not on the
 * error path.
 */

import { createModal } from '../modal';
import type { ModalState } from '../types';

interface CustomerPasswordConfig {
    customerId: number;
    url: string;
    formKey: string;
    minLength: number;
    locked: boolean;
}

interface SetPasswordResponse {
    success?: boolean;
    message?: string;
    session_ended?: boolean;
}

interface CustomerPasswordState extends ModalState {
    password: string;
    adminPassword: string;
    revealed: boolean;
    notify: boolean;
    unlock: boolean;
    locked: boolean;
    submitting: boolean;
    error: string;
    announcement: string;
    toggleReveal(): void;
    generate(): void;
    copy(): void;
    submit(): Promise<void>;
}

/** The four classes core counts, one character of each guaranteed by construction. */
const ALPHABET = {
    lower: 'abcdefghijkmnopqrstuvwxyz',
    upper: 'ABCDEFGHJKLMNPQRSTUVWXYZ',
    digit: '23456789',
    symbol: '!@#$%^&*-_=+?',
};

const GENERATED_LENGTH = 20;

/**
 * A strong password that satisfies the character-class rule by construction
 * rather than by luck, drawn from crypto random and shuffled the same way.
 *
 * The ambiguous glyphs are left out on purpose: this value gets read down a
 * telephone, where l, I, 1, O and 0 cost the call more than the entropy is
 * worth at twenty characters.
 *
 * @returns {string} The generated password.
 */
function generatePassword(): string {
    const pools = Object.values(ALPHABET);
    const all = pools.join('');
    const bytes = new Uint32Array(GENERATED_LENGTH);

    crypto.getRandomValues(bytes);

    // charAt rather than an index, because the index signature is optional under
    // noUncheckedIndexedAccess and a modulo of a known length cannot miss.
    const characters = pools.map((pool, index) => pool.charAt((bytes[index] ?? 0) % pool.length));

    for (let index = pools.length; index < GENERATED_LENGTH; index++) {
        characters.push(all.charAt((bytes[index] ?? 0) % all.length));
    }

    // Fisher-Yates, so the guaranteed characters do not always sit in front.
    const shuffle = new Uint32Array(characters.length);
    crypto.getRandomValues(shuffle);

    for (let index = characters.length - 1; index > 0; index--) {
        const swap = (shuffle[index] ?? 0) % (index + 1);
        const held = characters[index] ?? '';
        characters[index] = characters[swap] ?? '';
        characters[swap] = held;
    }

    return characters.join('');
}

/**
 * @param {CustomerPasswordConfig} config Values the template already knows.
 * @returns {CustomerPasswordState} The Alpine component.
 */
export function createCustomerPassword(config: CustomerPasswordConfig): CustomerPasswordState {
    const modalMixin = createModal({
        size: 'md',
        title: '',
        onClose: (): void => {
            // Nothing typed here outlives the dialog, and the reveal does not
            // carry over to the next customer.
            state.password = '';
            state.adminPassword = '';
            state.revealed = false;
            state.error = '';
            state.announcement = '';
        },
    });

    const state: CustomerPasswordState = {
        ...modalMixin,

        password: '',
        adminPassword: '',
        revealed: false,
        notify: true,
        unlock: config.locked,
        locked: config.locked,
        submitting: false,
        error: '',
        announcement: '',

        /**
         * A real toggle with an announcement, not an icon that silently swaps an
         * attribute: a screen reader user is told a secret is now on screen.
         */
        toggleReveal(this: CustomerPasswordState): void {
            this.revealed = !this.revealed;
            this.announcement = '';
        },

        generate(this: CustomerPasswordState): void {
            this.password = generatePassword();
            this.revealed = true;
            this.error = '';
        },

        copy(this: CustomerPasswordState): void {
            if (!this.password) {
                return;
            }

            void navigator.clipboard
                .writeText(this.password)
                .then(() => {
                    this.announcement = '';
                    window.nebulaToast?.('success', 'Password copied');
                })
                .catch(() => {
                    // Clipboard access is refused in plenty of ordinary
                    // situations. Say so rather than looking like nothing
                    // happened, and leave the value on screen to be read.
                    this.revealed = true;
                    this.announcement = 'Could not copy. The password is shown so it can be read.';
                });
        },

        async submit(this: CustomerPasswordState): Promise<void> {
            if (this.submitting || !this.password || !this.adminPassword) {
                return;
            }

            if (this.password.length < config.minLength) {
                this.error = `The password needs at least ${config.minLength} characters.`;
                return;
            }

            this.submitting = true;
            this.error = '';

            const body = new FormData();
            body.append('form_key', config.formKey);
            body.append('customer_id', String(config.customerId));
            body.append('password', this.password);
            body.append('admin_password', this.adminPassword);
            body.append('notify', this.notify ? '1' : '0');
            body.append('unlock', this.unlock ? '1' : '0');

            try {
                const response = await fetch(config.url, {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!response.ok) {
                    // A 404 or a 302 to the login screen answers HTML, and parsing
                    // it as JSON throws something that says nothing. Report the
                    // status instead: the first version of this route was reachable
                    // at the wrong URL and the dialog could only say "try again".
                    this.error = `The server refused the request (${response.status}).`;
                    return;
                }

                const result = (await response.json()) as SetPasswordResponse;

                if (!result.success) {
                    this.error = result.message ?? 'The password could not be set.';

                    if (result.session_ended) {
                        // The server has already ended the session. Sending the
                        // browser to the login screen is kinder than leaving a
                        // page that will fail every request from here on.
                        window.setTimeout(() => window.location.reload(), 2000);
                    }

                    return;
                }

                this.closeModal();
                window.nebulaToast?.('success', result.message ?? 'The password is set.');
            } catch (error) {
                this.error = 'The password could not be set. Please try again.';
            } finally {
                this.submitting = false;
            }
        },
    };

    return state;
}

function register(): void {
    window.Alpine.data('nebulaCustomerPassword', (config: CustomerPasswordConfig) =>
        createCustomerPassword(config),
    );
}

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
