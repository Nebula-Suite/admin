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
 */

const GROUP_SELECTOR = '.nebula-config-group';

function openTarget(): void {
    const hash = window.location.hash;
    if (!hash.startsWith('#row_')) return;

    // getElementById rather than querySelector(hash), which would need CSS.escape: a config path
    // can contain characters that are legal in an id and not in a bare selector.
    const target = document.getElementById(hash.slice(1));
    if (!target || !target.matches(GROUP_SELECTOR)) return;

    const details = target.querySelector('details');
    if (details) details.open = true;

    // After opening, so the position is measured against the expanded height.
    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

export function bootConfigDeepLink(): void {
    if (!document.querySelector(GROUP_SELECTOR)) return;

    openTarget();
    window.addEventListener('hashchange', openTarget);
}
