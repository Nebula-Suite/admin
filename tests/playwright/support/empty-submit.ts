import type { Page } from '@playwright/test';

/**
 * The oracle for phase 4.1: after submitting, did ANYTHING happen?
 *
 * "Posts and returns the same page with no message" is the signature of every defect the
 * silent-failures plan exists because of. New Invoice could not be submitted, the Tax Rate save
 * button was inert, Create Order's Submit Order did nothing — and every one of those screens
 * rendered correctly, logged nothing, and passed a green gate. Loading the page proves almost
 * nothing. Completing the action is what found all nine.
 *
 * An EMPTY submit is the cheapest version of that question and the only one that needs no fixture
 * data and creates nothing: a create screen whose required fields are blank must refuse, and it
 * must SAY it refused. Silence is the bug, whichever layer the silence is in.
 */

/** Anything that counts as the screen having answered. Order matters only for the report. */
export const OUTCOME_SELECTORS: Array<[string, string]> = [
    // Nebula's own field-level validation, and core's two.
    ['field-error', '.nebula-field-error, .admin__field-error, .mage-error, [aria-invalid="true"]'],
    // Page-level messages. `.messages` is core's, the toast is Nebula's own.
    ['page-message', '.messages .message, .nebula-toast, .nebula-message, [role="alert"]'],
    // The browser's own constraint UI leaves no DOM, so it is detected separately below.
];

export type SubmitOutcome = {
    route: string;
    clicked: string | null;
    kind: 'field-error' | 'page-message' | 'native-invalid' | 'navigated' | 'SILENT' | 'no-control';
    detail: string;
    urlChanged: boolean;
    createdId: string | null;
    /** The document was replaced — the form posted and the server answered. See `markDocument`. */
    roundTripped: boolean;
};

/** localStorage key under which the landing page workflow drawer remembers it has been shown. */
const WORKFLOW_SEEN_KEY = 'nebula.landingPage.workflowSeen';

/**
 * Stop the first-visit workflow drawer from opening on every page this test loads.
 *
 * A fresh Playwright context has empty storage, so the drawer opens as a modal on the landing page
 * screens and its backdrop covers Save. Presetting the flag the page itself sets keeps the drawer
 * closed without reaching into its markup.
 *
 * @param {Page} page Page about to navigate.
 * @returns {Promise<void>}
 */
export async function suppressWorkflowDrawer(page: Page): Promise<void> {
    await page.addInitScript((key: string) => {
        try { window.localStorage.setItem(key, '1'); } catch { /* storage blocked, drawer may open */ }
    }, WORKFLOW_SEEN_KEY);
}

/**
 * Put a mark on THIS document, so "was the document replaced" can be asked afterwards.
 *
 * A create screen can answer from the browser (a validator marks fields, nothing posts) or from the
 * server (it posts, comes back, and says something). The URL is not enough to tell the second from
 * a dead button: `tax/rate/add` posts to `tax/rate/save` and is redirected back to the SAME url, so
 * `page.url()` is identical before and after a working submit and after a submit that never
 * happened.
 *
 * This is deliberately NOT another attempt to observe the admin message. Trap 17 records six
 * designs for that, every one of which passed alone and failed under a loaded suite; there is no
 * seventh here. It answers a smaller and completely reliable question — did the browser throw this
 * document away — which is enough to separate "posted and came back" from "the button did nothing",
 * and not enough to tell either of those from "came back saying nothing".
 */
export async function markDocument(page: Page): Promise<void> {
    await page.evaluate(() => {
        (window as unknown as Record<string, unknown>).__nebulaSubmitProbe = 1;
    }).catch(() => {});
}

/** True when the mark is gone, meaning the document was replaced. Errs towards true. */
export async function documentWasReplaced(page: Page): Promise<boolean> {
    return page.evaluate(
        () => (window as unknown as Record<string, unknown>).__nebulaSubmitProbe === undefined,
    ).catch(() => true);
}

/**
 * The control that submits the form, chosen the way a merchant would choose it.
 *
 * Exactly "Save" first, because most Nebula toolbars carry Save and Save & Continue and the two
 * are different actions (phase 1.3). Anything else that reads like a primary create action after
 * that. Never a Delete, never a Back, never something in a drawer nobody opened.
 */
export async function findSubmitControl(page: Page): Promise<string | null> {
    return page.evaluate(() => {
        const candidates = [...document.querySelectorAll<HTMLElement>('button, input[type=submit]')]
            .filter((b) => b.offsetParent !== null && !(b as HTMLButtonElement).disabled);

        const label = (b: HTMLElement) =>
            ((b as HTMLInputElement).value || b.textContent || '').replace(/\s+/g, ' ').trim();

        const exact = candidates.find((b) => label(b) === 'Save');
        const primary = exact
            ?? candidates.find((b) => /^Save\b/.test(label(b)) && !/Continue/i.test(label(b)))
            ?? candidates.find((b) => /^(Save|Create|Submit)\b/.test(label(b)));

        if (!primary) return null;
        primary.setAttribute('data-nebula-submit-probe', '1');
        return label(primary);
    });
}

export type OutcomeSnapshot = { fieldErrors: number; messages: string[] };

/**
 * What the page is saying right now, so that what it says AFTER the click can be compared to it.
 *
 * THE FIRST VERSION OF THIS ORACLE DID NOT DO THIS, and it was wrong in the way this whole plan is
 * about. It asked "is there an element matching a validation selector on the page" after the
 * click, and answered yes on all 26 screens. That is not the same question as "did the screen
 * respond": a form that ships one `aria-invalid` control from the server, or a page that already
 * carries a message from a previous action, answers yes while the Save button does nothing at all.
 * A detector that cannot fail is not evidence, and it would have read as 26 green screens.
 *
 * So the outcome is a DIFFERENCE. More failed fields than before, or a message that was not there
 * before, or the browser's own constraint API refusing, or the URL moving.
 */
export async function snapshotOutcome(page: Page): Promise<OutcomeSnapshot> {
    return page.evaluate((pairs) => {
        const [, fieldSelector] = pairs[0];
        const [, messageSelector] = pairs[1];
        return {
            fieldErrors: document.querySelectorAll(fieldSelector).length,
            messages: [...document.querySelectorAll(messageSelector)]
                .map((m) => (m.textContent || '').replace(/\s+/g, ' ').trim())
                .filter(Boolean),
        };
    }, OUTCOME_SELECTORS);
}

/** A record id in a URL, which is how a create screen says it created something. */
export function createdIdFrom(url: string): string | null {
    const match = url.match(/\/(?:[a-z_]*_?id)\/(\d+)/i);
    return match ? match[1] : null;
}
