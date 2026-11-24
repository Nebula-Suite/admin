/**
 * Open the config group a `#row_...` fragment points at.
 *
 * The Cmd-K palette indexes config sections and groups (see
 * `Nebula\Core\ViewModel\CommandPalette`) and links a group as
 * `.../system_config/edit/section/sales/#row_sales_gift_options`, which is the id
 * `Config\Block\System\Config\Form` gives the group's wrapper.
 *
 * The browser will happily scroll to that wrapper, and the user will see a heading and nothing
 * else: Nebula renders every config group as a COLLAPSED `<details class="nebula-fieldset-card">`.
 * Arriving at a closed accordion having searched for the setting inside it is the same shape of
 * silent nothing this theme keeps finding, so the fragment opens it.
 *
 * Runs on `hashchange` as well as load, because the palette is available ON the config page: a
 * jump between two groups of the same section changes only the fragment and fires no navigation.
 *
 * A fragment can also name one field row (`#row_general_store_information_name`), which is how the
 * scope hint popover links "Edit in <store view>". Then the group around it opens, the row is
 * marked with `is-deep-link-target` and its control gets focus.
 */

const GROUP_SELECTOR = '.nebula-config-group';
const FIELD_ROW_CLASS = 'is-deep-link-target';

function openTarget(): void {
    const hash = window.location.hash;
    if (!hash.startsWith('#row_')) return;

    // getElementById rather than querySelector(hash), which would need CSS.escape: a config path
    // can contain characters that are legal in an id and not in a bare selector.
    const target = document.getElementById(hash.slice(1));
    if (!target) return;
    if (target.matches(GROUP_SELECTOR)) {
        const details = target.querySelector('details');
        if (details) details.open = true;

        // After opening, so the position is measured against the expanded height.
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        return;
    }
    if (target.closest(GROUP_SELECTOR)) openField(target);
}

/**
 * Open the group around one config field row, scroll the row into view, mark it and focus its control.
 *
 * @param row The `row_...` element of the field.
 */
function openField(row: HTMLElement): void {
    const details = row.closest('details');
    if (details) details.open = true;
    document.querySelectorAll(`.${FIELD_ROW_CLASS}`).forEach((other) => other.classList.remove(FIELD_ROW_CLASS));
    row.classList.add(FIELD_ROW_CLASS);
    row.scrollIntoView({ behavior: 'smooth', block: 'center' });
    const control = document.getElementById(row.id.slice('row_'.length));
    if (control instanceof HTMLElement) focusWhenAllowed(control);
}

/**
 * Focus an element, retrying for a moment: right after a navigation Chromium can refuse focus()
 * without an error while the page is still render blocked. Stops when the user moved focus.
 *
 * @param control The element to focus.
 * @param framesLeft Attempts left, one per animation frame.
 */
function focusWhenAllowed(control: HTMLElement, framesLeft = 120): void {
    const active = document.activeElement;
    if (active === control || (active && active !== document.body && framesLeft < 120)) return;
    control.focus({ preventScroll: true });
    if (document.activeElement !== control && framesLeft > 0) {
        requestAnimationFrame(() => focusWhenAllowed(control, framesLeft - 1));
    }
}

export function bootConfigDeepLink(): void {
    if (!document.querySelector(GROUP_SELECTOR)) return;

    openTarget();
    window.addEventListener('hashchange', openTarget);
}
