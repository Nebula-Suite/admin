/**
 * On-page notice for legacy calls the root template's shims swallowed.
 *
 * `root.phtml` defines stubs for `require()`, `define()`, `Fieldset.*`,
 * `fireEvent()` and `toggleValueElements()` on pages that do not load the
 * legacy admin shell. Each stub warns on the console and records the call in
 * `window.NebulaInertCalls`, then dispatches `nebula:inert-shim`. The console
 * is only read by someone who already suspects something; this puts a small
 * pill on the page instead, so a developer opening a vendor screen sees "3
 * legacy calls swallowed" without going looking.
 *
 * The pill is a per-administrator choice (#325): `window.Nebula.inertNotice`
 * carries the answer, computed server-side by
 * `Nebula\Component\Model\Diagnostics\InertNoticePreference` and defaulting to
 * developer mode for anyone who has never answered. The console warnings are
 * NOT gated on it and must never be: a witness an operator can switch off is
 * not a witness. This only decides whether the summary is drawn.
 *
 * Never gates behaviour — the calls are swallowed either way.
 */
import { t } from '../i18n';

const PILL_ID = 'nebula-inert-notice';

interface InertCall {
    shim: string;
    caller: string;
}

/** One row of the grouped breakdown: a shim, or a shim at one call site. */
interface InertGroup {
    shim: string;
    caller: string;
    count: number;
}

function calls(): InertCall[] {
    return window.NebulaInertCalls ?? [];
}

/**
 * Whether to draw the pill for this administrator.
 *
 * Falls back to developer mode when the flag is absent, so a page rendered
 * before #325 (or by a theme that does not emit it) behaves as it did.
 */
function pillEnabled(): boolean {
    return window.Nebula?.inertNotice ?? window.Nebula?.developerMode ?? false;
}

/**
 * Collapse the ledger into one row per shim and call site, with a count.
 *
 * The raw ledger repeats: a screen that calls `toggleValueElements()` on every
 * field logs it forty times from one line, and forty identical rows hide the
 * one other call that matters. Grouping is what makes the console dump usable
 * on the screens with the most to say (#325).
 */
export function groupInertCalls(recorded: InertCall[]): InertGroup[] {
    const groups = new Map<string, InertGroup>();

    for (const call of recorded) {
        // JSON rather than a delimiter: a caller frame can contain any character,
        // and a key built by concatenation would merge two different call sites.
        const key = JSON.stringify([call.shim, call.caller]);
        const existing = groups.get(key);
        if (existing) {
            existing.count += 1;
        } else {
            groups.set(key, { shim: call.shim, caller: call.caller, count: 1 });
        }
    }

    return [...groups.values()].sort((a, b) => b.count - a.count);
}

/** "require() x3, fireEvent()" — the shims, worst offender first. */
function summarise(recorded: InertCall[]): string {
    const perShim = new Map<string, number>();
    for (const call of recorded) {
        perShim.set(call.shim, (perShim.get(call.shim) ?? 0) + 1);
    }

    return [...perShim.entries()]
        .sort((a, b) => b[1] - a[1])
        .map(([shim, count]) => (count > 1 ? `${shim} x${count}` : shim))
        .join(', ');
}

function render(): void {
    // Checked here as well as at install time: the listener outlives a preference
    // flip in tests, and a pill on a screen whose owner switched it off would be
    // the bug this option exists to prevent.
    if (!pillEnabled()) {
        return;
    }

    const recorded = calls();
    if (recorded.length === 0) {
        return;
    }

    let pill = document.getElementById(PILL_ID);
    if (!pill) {
        pill = document.createElement('button');
        pill.id = PILL_ID;
        pill.setAttribute('type', 'button');
        pill.className = 'nebula-dev-notice';
        pill.addEventListener('click', () => {
            // eslint-disable-next-line no-console
            console.table(groupInertCalls(calls()));
        });
        document.body.appendChild(pill);
    }

    pill.textContent = t(
        '%1 legacy call(s) swallowed on this page: %2. Details are in the console.',
        recorded.length,
        summarise(recorded),
    );
}

export function installInertNotice(): void {
    if (!pillEnabled()) {
        return;
    }

    document.addEventListener('nebula:inert-shim', render);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', render, { once: true });
    } else {
        render();
    }
}
