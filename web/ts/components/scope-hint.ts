/**
 * AvS_ScopeHint popover, without RequireJS.
 *
 * The extension prints a badge (the number of scope overrides) next to a config field and relies on
 * `data-mage-init` to open its panel. Nebula runs no mage-init, so the bare count showed under the
 * field. One delegated listener opens and closes the panel; the styling is in config/scope-hint.css.
 *
 * The grouped config popover also has chips (one per scope with an override). A chip only marks itself;
 * it never changes the admin scope. Arrow keys move through the chips, Escape closes and returns focus
 * to the badge.
 */

const POPOVER = '.scopehint-popover';
const TRIGGER = '.scopehint-trigger';
const PANEL = '.scopehint-panel';
const CHIP = '.scopehint-chip';
const MENU = '.scopehint-menu';

/**
 * Show or hide one popover's panel and keep aria-expanded in step.
 *
 * @param popover The `.scopehint-popover` root.
 * @param open Whether the panel should be visible.
 */
function setOpen(popover: Element, open: boolean): void {
    const panel = popover.querySelector<HTMLElement>(PANEL);
    const trigger = popover.querySelector<HTMLElement>(TRIGGER);
    if (!panel || !trigger) return;
    panel.hidden = !open;
    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) place(popover);
}

/**
 * Pin an open grouped panel under its badge. The panel is position: fixed because the config value
 * cell and the fieldset card clip their overflow, which would cut an absolutely positioned panel.
 * It flips above the badge when there is more room there.
 *
 * @param popover The `.scopehint-popover` root.
 */
function place(popover: Element): void {
    const panel = popover.querySelector<HTMLElement>(MENU);
    const trigger = popover.querySelector<HTMLElement>(TRIGGER);
    if (!panel || !trigger || panel.hidden) return;
    const anchor = trigger.getBoundingClientRect();
    const height = panel.offsetHeight;
    const gap = 8;
    const below = window.innerHeight - anchor.bottom - gap;
    const top = below >= height || below >= anchor.top - gap ? anchor.bottom + gap : anchor.top - gap - height;
    const left = Math.max(gap, Math.min(anchor.left, window.innerWidth - panel.offsetWidth - gap));
    panel.style.top = `${Math.max(gap, top)}px`;
    panel.style.left = `${left}px`;
}

/** Re-pin every open grouped panel, after a scroll or resize. */
function placeAll(): void {
    document.querySelectorAll(POPOVER).forEach(place);
}

/**
 * The chips of one popover, in reading order.
 *
 * @param popover The `.scopehint-popover` root.
 * @returns The chip buttons, empty for a popover without chips.
 */
function chips(popover: Element): HTMLElement[] {
    return Array.from(popover.querySelectorAll<HTMLElement>(CHIP));
}

/**
 * Mark one chip as the highlighted scope and clear the others. Pressing the marked chip again clears it.
 * Never navigates or switches the admin scope.
 *
 * @param popover The `.scopehint-popover` root.
 * @param chip The chip that was activated.
 */
function highlight(popover: Element, chip: HTMLElement): void {
    const wasPressed = chip.getAttribute('aria-pressed') === 'true';
    chips(popover).forEach((other) => other.setAttribute('aria-pressed', 'false'));
    chip.setAttribute('aria-pressed', wasPressed ? 'false' : 'true');
}

/**
 * Move focus between the chips of a popover.
 *
 * @param popover The `.scopehint-popover` root.
 * @param from The element that has focus now: a chip or the badge.
 * @param key The pressed navigation key.
 * @returns Whether the key was handled.
 */
function moveFocus(popover: Element, from: Element | null, key: string): boolean {
    const items = chips(popover);
    if (items.length === 0) return false;
    const index = from ? items.indexOf(from as HTMLElement) : -1;
    let next: number;
    if (key === 'Home') next = 0;
    else if (key === 'End') next = items.length - 1;
    else if (key === 'ArrowDown' || key === 'ArrowRight') next = Math.min(index + 1, items.length - 1);
    else if (key === 'ArrowUp' || key === 'ArrowLeft') next = Math.max(index - 1, 0);
    else return false;
    items[next]?.focus();
    return true;
}

/**
 * Close every open popover except the one given.
 *
 * @param except Popover to leave alone, if any.
 */
function closeAll(except?: Element | null): void {
    document.querySelectorAll(POPOVER).forEach((popover) => {
        if (popover !== except) setOpen(popover, false);
    });
}

/** Wire the scope hint popovers on the page. Safe to call once; it delegates from the document. */
export function bootScopeHint(): void {
    window.addEventListener('resize', placeAll);
    window.addEventListener('scroll', placeAll, true);
    document.addEventListener('click', (event) => {
        const target = event.target as Element | null;
        const popover = target?.closest(POPOVER) ?? null;
        closeAll(popover);
        if (!popover || !target) return;
        const chip = target.closest<HTMLElement>(CHIP);
        if (chip) {
            highlight(popover, chip);
        } else if (target.closest(TRIGGER)) {
            event.preventDefault();
            const panel = popover.querySelector<HTMLElement>(PANEL);
            const open = panel?.hidden ?? false;
            setOpen(popover, open);
            if (open) chips(popover)[0]?.focus();
        } else if (target.closest('.scopehint-close')) {
            setOpen(popover, false);
        }
    });
    document.addEventListener('keydown', (event) => {
        const active = document.activeElement;
        const popover = active?.closest(POPOVER) ?? null;
        if (event.key === 'Escape') {
            const trigger = popover?.querySelector<HTMLElement>(TRIGGER);
            closeAll();
            if (trigger) trigger.focus();
            return;
        }
        if (!popover) return;
        const panel = popover.querySelector<HTMLElement>(PANEL);
        if (event.key === 'ArrowDown' && active?.closest(TRIGGER) && panel?.hidden) {
            event.preventDefault();
            setOpen(popover, true);
            chips(popover)[0]?.focus();
        } else if (panel && !panel.hidden && moveFocus(popover, active, event.key)) {
            event.preventDefault();
        }
    });
}

export const __scopeHint = { setOpen, closeAll, highlight, moveFocus };
