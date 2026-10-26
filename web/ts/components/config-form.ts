/**
 * System Config fieldset — a thin wrapper around a native <details>/<summary>.
 *
 * The browser owns open/close (clicking the <summary>); this component only:
 *   - mirrors the open state into Magento's `config_state[...]` hidden input
 *     (the markup binds `:value="open ? 1 : 0"`, and `@toggle` keeps `open` in
 *     sync with the native [open] attribute), and
 *   - runs the pin AJAX, forcing the <details> open when a section is pinned.
 */
interface NebulaFieldsetState {
    open: boolean;
    pinned: boolean;
    sectionId: string;
    pinUrl: string;
    $el: HTMLDetailsElement;
    togglePin(): Promise<void>;
}

function createNebulaFieldset(
    initialOpen: boolean,
    initialPinned: boolean,
    sectionId: string,
    pinUrl: string,
) {
    return {
        open: initialOpen,
        pinned: initialPinned,
        sectionId,
        pinUrl,
        async togglePin(this: NebulaFieldsetState): Promise<void> {
            try {
                const formKey = document.querySelector<HTMLInputElement>('[name=form_key]')?.value ?? '';
                const resp = await fetch(this.pinUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                    body: new URLSearchParams({ section: this.sectionId, form_key: formKey }),
                });
                const data = await resp.json() as { success?: boolean; pinned?: boolean };
                if (data.success) {
                    this.pinned = !!data.pinned;
                    // Pinned sections stay open — opening the <details> fires the
                    // native `toggle`, which syncs `open` (and the hidden input).
                    if (data.pinned && this.$el) {
                        this.$el.open = true;
                    }
                }
            } catch (e) {
                console.error('Pin failed:', e);
            }
        },
    };
}

interface NebulaConfigFieldState {
    inherited: boolean;
    onToggle(el: HTMLInputElement): void;
}

function createNebulaConfigField(isInherited: boolean): NebulaConfigFieldState {
    return {
        inherited: isInherited,
        onToggle(el: HTMLInputElement): void {
            this.inherited = el.checked;
            const row = el.closest('.nebula-config-field');
            row?.querySelectorAll<HTMLElement>('select, input:not(.nebula-inherit-checkbox), textarea').forEach((inp) => {
                (inp as HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement).disabled = el.checked;
            });
        },
    };
}

interface NebulaObscureFieldState {
    revealed: boolean;
    dirty: boolean;
    input: HTMLInputElement | null;
    initial: string;
    $el: HTMLElement;
    init(): void;
    onInput(): void;
    toggle(): void;
}

/**
 * The reveal-before-save eye on an obscured (encrypted) config field.
 *
 * The eye works on unsaved input only, and that is a contract rather than a
 * choice: the backend model never sends the stored value to the browser — a
 * saved field renders Magento's `******` placeholder — so there is nothing
 * saved to reveal. Revealing the pristine field would show the placeholder as
 * if it were the key, which is why the eye stays disabled until the value
 * differs from what the server rendered, and hides again the moment it does
 * not (a save reloads the page, so a saved field is pristine by definition).
 *
 * The input element belongs to Magento's Obscure renderer, not to us, so the
 * component adopts it (type flips, input listener) instead of binding
 * attributes on it.
 *
 * @returns {NebulaObscureFieldState} The Alpine component; `$el` arrives from Alpine at mount.
 */
function createNebulaObscureField() {
    return {
        revealed: false,
        dirty: false,
        input: null,
        initial: '',

        init(this: NebulaObscureFieldState): void {
            this.input = this.$el.querySelector('input');
            this.initial = this.input?.value ?? '';
            this.input?.addEventListener('input', () => this.onInput());
        },

        onInput(this: NebulaObscureFieldState): void {
            this.dirty = (this.input?.value ?? '') !== this.initial;
            if (!this.dirty && this.revealed) {
                this.revealed = false;
                if (this.input) {
                    this.input.type = 'password';
                }
            }
        },

        toggle(this: NebulaObscureFieldState): void {
            if (!this.dirty || !this.input || this.input.disabled) {
                return;
            }
            this.revealed = !this.revealed;
            this.input.type = this.revealed ? 'text' : 'password';
        },
    };
}

export { createNebulaObscureField };

export function registerConfigForm(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaFieldset', (
            initialOpen: boolean,
            initialPinned: boolean,
            sectionId: string,
            pinUrl: string,
        ) => createNebulaFieldset(initialOpen, initialPinned, sectionId, pinUrl));

        window.Alpine.data('nebulaConfigField', (isInherited: boolean) =>
            createNebulaConfigField(isInherited),
        );

        window.Alpine.data('nebulaObscureField', () => createNebulaObscureField());
    });
}
