/**
 * Finds the stuck bar that covers the top of the focused control.
 * @param field The focused control.
 * @returns The bar, or null when nothing covers the control or it is scrolled out of view.
 */
function coveringBar(field: HTMLElement): Element | null {
    const box = field.getBoundingClientRect();
    if (box.bottom <= 0) return null;
    let element = document.elementFromPoint(box.left + box.width / 2, Math.max(box.top, 0) + 1);
    while (element && !element.contains(field)) {
        const { position } = getComputedStyle(element);
        if (position === 'sticky' || position === 'fixed') return element;
        element = element.parentElement;
    }
    return null;
}

/**
 * Finds what has to scroll to move a control away from a bar.
 * @param field The focused control.
 * @param bar The bar that covers it.
 * @returns The scroll box that holds both, or the window.
 */
function scrollerFor(field: HTMLElement, bar: Element): Element | Window {
    for (let box = field.parentElement; box && box !== document.body; box = box.parentElement) {
        const scrolls = /auto|scroll/.test(getComputedStyle(box).overflowY);
        if (scrolls && box.scrollHeight > box.clientHeight && box.contains(bar)) return box;
    }
    return window;
}

/**
 * Scrolls a focused control out from under the sticky bars. Chrome scrolls a textarea to its caret
 * and ignores `scroll-margin-top`, so CSS alone cannot keep it clear.
 * A control too tall to fit is only moved when none of it shows, so the caret stays put.
 * @param field The focused control.
 */
export function uncover(field: HTMLElement): void {
    // Each pass clears one bar; bars stack, so a lower one can still be on top.
    for (let pass = 0; pass < 3; pass++) {
        const bar = coveringBar(field);
        if (!bar) return;
        const cover = bar.getBoundingClientRect().bottom;
        const { top, bottom, height } = field.getBoundingClientRect();
        if (height > window.innerHeight - cover && bottom > cover) return;
        scrollerFor(field, bar).scrollBy({ top: top - cover, behavior: 'instant' });
    }
}

/**
 * Uncovers controls that receive focus from the keyboard or a script. A pointer press is left alone,
 * so the page never moves under a click or a selection drag.
 */
export function installFocusUncover(): void {
    let pressed = false;
    const release = (): void => {
        pressed = false;
    };
    document.addEventListener('pointerdown', () => (pressed = true), true);
    document.addEventListener('pointerup', release, true);
    document.addEventListener('pointercancel', release, true);
    document.addEventListener('focusin', (event) => {
        const field = event.target;
        if (pressed || !(field instanceof HTMLElement)) return;
        requestAnimationFrame(() => uncover(field));
    });
}
