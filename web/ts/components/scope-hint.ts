/**
 * AvS_ScopeHint popover, without RequireJS.
 *
 * The extension prints a badge (the number of scope overrides) next to a config field and relies on
 * `data-mage-init` to open its panel. Nebula runs no mage-init, so the bare count showed under the
 * field. One delegated listener opens and closes the panel; the styling is in config/scope-hint.css.
 */

const POPOVER = '.scopehint-popover';
const TRIGGER = '.scopehint-trigger';
const PANEL = '.scopehint-panel';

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
    document.addEventListener('click', (event) => {
        const target = event.target as Element | null;
        const popover = target?.closest(POPOVER) ?? null;
        closeAll(popover);
        if (!popover || !target) return;
        if (target.closest(TRIGGER)) {
            event.preventDefault();
            const panel = popover.querySelector<HTMLElement>(PANEL);
            setOpen(popover, panel?.hidden ?? false);
        } else if (target.closest('.scopehint-close')) {
            setOpen(popover, false);
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeAll();
    });
}

export const __scopeHint = { setOpen, closeAll };
