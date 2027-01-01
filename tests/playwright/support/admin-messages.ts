import { expect, type Page } from '@playwright/test';

/**
 * Catch an admin message before it disappears.
 *
 * THE MESSAGE IS A TRANSIENT. Magento writes it into the session and renders it into the next
 * document; `toast.ts` then adopts it out of its `.messages` container into a toast, and the toast
 * dismisses itself after a few seconds. Everything about observing it is a race, and five designs
 * were tried against a loaded suite before this one. Each is recorded because each looked right:
 *
 *   1. `locator(...).waitFor({ state: 'attached' })` — returns at once on an unrelated match, or
 *      waits out its whole timeout while the message appears and goes.
 *   2. Polling `page.content()` at 400ms, then at 200ms — serialising a large admin document costs
 *      more than the interval, so the true sampling rate is far coarser than it looks.
 *   3. A `MutationObserver` installed with `addInitScript` — closer, but during incremental parsing
 *      an element is inserted BEFORE its text node arrives, so the message reads as empty at
 *      exactly the moment it is seen.
 *   4. Keeping the navigation response body — `response.text()` is not reliably available for a
 *      document navigation once the page has moved on, and the failure is a silent empty string.
 *   5. This one: a cheap `evaluate` returning only the message text, polled from the instant of the
 *      click rather than after the page settles. `networkidle` is the trap in 1 to 4 — under load
 *      it resolves long after DOMContentLoaded, by which time the toast has already gone.
 *
 * TRAP 4 still governs the selector: the hidden `.messages` container counts, because `toast.ts`
 * sets display:none on it. What is read is text in the tree, never what is visible.
 */

/** Where an admin message lands, hidden container included. */
export const MESSAGE_SELECTOR = '.messages .message, .nebula-toast, .nebula-message, [role="alert"]';

/** Whatever the page is saying at this instant. Cheap enough to ask ten times a second. */
export async function currentMessages(page: Page): Promise<string[]> {
    return page.evaluate((selector) => [...document.querySelectorAll(selector)]
        .map((element) => (element.textContent || '').replace(/\s+/g, ' ').trim())
        .filter(Boolean), MESSAGE_SELECTOR).catch(() => [] as string[]);
}

/**
 * Poll for a message from now until `timeoutMs`, and return the first thing said.
 *
 * Start this immediately after the click and do NOT wait for the page to settle first — settling is
 * what loses the toast.
 */
export async function waitForMessages(page: Page, timeoutMs = 20_000): Promise<string[]> {
    const deadline = Date.now() + timeoutMs;
    for (;;) {
        const said = await currentMessages(page);
        if (said.length > 0) return said;
        if (Date.now() > deadline) return [];
        await page.waitForTimeout(100);
    }
}

/**
 * Polls from the click until the admin says `text`. An unrelated alert can answer first, so this
 * waits for the named message and not for any.
 *
 * @param {Page} page The admin page.
 * @param {string} text Part of the message to wait for.
 * @returns {Promise<void>}
 */
export async function expectMessage(page: Page, text: string): Promise<void> {
    await expect.poll(async () => (await currentMessages(page)).join(' '), { timeout: 20_000, intervals: [100] })
        .toContain(text);
}
