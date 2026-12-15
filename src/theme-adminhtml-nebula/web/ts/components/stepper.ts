/**
 * nebulaStepper — the numeric stepper primitive.
 *
 * Deliberately NOT `type="number"`. The native control brings the stepper for
 * free and, with it, a wheel over a focused field that silently changes the
 * value. On a quantity that becomes an invoice or a shipment that is a worse
 * failure than the typing it saves, because nothing on the screen says the
 * number moved. So the input stays `type="text"` with `inputmode="decimal"`
 * and the stepping is ours: the two buttons, and ArrowUp/ArrowDown on the
 * field, which is the keyboard affordance the native control would have given.
 *
 * The DOM input is the source of truth on load, not the config: these fields
 * are rendered by Magento blocks that already put the server's value in the
 * `value` attribute, and a component that re-rendered it from its own config
 * would be one refactor away from posting a stale quantity. Nothing binds the
 * input's value, so a stepper that fails to boot leaves a working text field.
 *
 * Every programmatic change dispatches a bubbling `change`. The credit memo
 * screen enables its "Update Qty's" button by listening for `change` on
 * `.qty-input`, and the shipment screen validates `.qty-item` on submit, so a
 * stepper that mutated `input.value` in silence would leave Update dead after
 * a click on `+`.
 *
 * The input is found once in `init()` and kept in a closure. Two reasons, both
 * measured: Alpine runs `init()` before it walks the children that register
 * `x-ref`, so a ref is not there yet; and `$el` is injected per element, so
 * `this.$el` inside a method reached from `@click` on the minus button is the
 * BUTTON, not the group. The first version read `this.$el` in `publish()`, and
 * the buttons moved the component's own state while the posted input kept the
 * value it was rendered with — no error, and no sign of it until the disabled
 * states and the field disagreed.
 */

export interface StepperConfig {
    /** Lower bound, inclusive. Null means unbounded. */
    min?: number | null;
    /** Upper bound, inclusive. Null means unbounded. */
    max?: number | null;
    /** How much one press of a button or an arrow key moves the value. */
    step?: number;
    /** Decimal places kept when formatting. 0 renders whole numbers. */
    decimals?: number;
}

export interface StepperState {
    value: string;
    min: number | null;
    max: number | null;
    step: number;
    decimals: number;
    /** Alpine fills this with the root element; tests set it by hand. */
    $el?: HTMLElement;
    readonly current: number;
    readonly canDecrease: boolean;
    readonly canIncrease: boolean;
    init(): void;
    stepBy(delta: number): void;
    onInput(raw: string): void;
    normalise(): void;
    publish(): void;
    syncFrom(raw: unknown): void;
}

/**
 * Round to `decimals` and drop trailing zeros, so a whole number reads as "4"
 * rather than "4.00" and a decimal qty still reads as "1.5". Going through
 * `toFixed` first is what keeps 0.1 + 0.2 from arriving as 0.30000000000000004.
 *
 * @param {number} value Raw number.
 * @param {number} decimals Places to keep.
 * @returns {string} The formatted value.
 */
function format(value: number, decimals: number): string {
    return String(Number(value.toFixed(decimals)));
}

/**
 * @param {number} value Raw number.
 * @param {number|null} min Lower bound, or null for unbounded.
 * @param {number|null} max Upper bound, or null for unbounded.
 * @returns {number} `value` moved inside the bounds.
 */
function clamp(value: number, min: number | null, max: number | null): number {
    let next = value;
    if (min !== null && next < min) {
        next = min;
    }
    if (max !== null && next > max) {
        next = max;
    }

    return next;
}

/**
 * @param {StepperConfig} config Bounds and granularity.
 * @returns {StepperState} The Alpine data object.
 */
export function createStepper(config: StepperConfig = {}): StepperState {
    /** The field this stepper drives, resolved once from the group element. */
    let input: HTMLInputElement | null = null;

    return {
        value: '',
        min: config.min ?? 0,
        max: config.max ?? null,
        step: config.step && config.step > 0 ? config.step : 1,
        decimals: config.decimals ?? 0,

        init(): void {
            input = this.$el?.querySelector('input') ?? null;
            this.value = input?.value ?? '';
        },

        get current(): number {
            const parsed = parseFloat(this.value);

            return Number.isFinite(parsed) ? parsed : (this.min ?? 0);
        },

        get canDecrease(): boolean {
            return this.min === null || this.current > this.min;
        },

        get canIncrease(): boolean {
            return this.max === null || this.current < this.max;
        },

        stepBy(delta: number): void {
            this.value = format(
                clamp(this.current + delta * this.step, this.min, this.max),
                this.decimals
            );
            this.publish();
        },

        onInput(raw: string): void {
            // Typing is left alone until blur. Clamping mid-keystroke turns "10"
            // into "1" on the way to "10" whenever the max is a single digit,
            // which is most rows on most orders.
            this.value = raw;
        },

        normalise(): void {
            this.value = format(clamp(this.current, this.min, this.max), this.decimals);
            this.publish();
        },

        publish(): void {
            if (!input || input.value === this.value) {
                return;
            }
            input.value = this.value;
            // `input` first, then `change`. Alpine's `x-model` listens for `input` on a
            // text field, so a model-bound host (the product picker's `x-for` rows) only
            // learns about a button press through it; the page binders that predate this
            // component listen for `change`. Both are needed and neither is redundant.
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        },

        /**
         * Take a value the host owns. The other direction of a model-bound host: the
         * partial renders `x-effect="syncFrom(expr)"`, so anything that changes the
         * model — a sibling control, a server round trip — reaches the bounds getters,
         * which read `this.value` and would otherwise still be showing the DOM value
         * this component read at init.
         *
         * Guarded against the loop it would otherwise close: a button press writes the
         * input, which fires `input`, which updates the model, which re-runs the effect.
         * Landing back on the same string ends there.
         *
         * @param {unknown} raw Whatever the bound expression currently evaluates to.
         * @returns {void}
         */
        syncFrom(raw: unknown): void {
            if (raw === null || raw === undefined || raw === '') {
                return;
            }
            const next = String(raw);
            if (next !== this.value) {
                this.value = next;
            }
        },
    };
}

export function registerStepper(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaStepper', (config: StepperConfig) => createStepper(config));
    });
}
