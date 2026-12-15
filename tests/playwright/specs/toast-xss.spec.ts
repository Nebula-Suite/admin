import { test, expect } from '@playwright/test';
import { env } from '../support/env';

/**
 * Security regression for fix #3 (DOM XSS): the Nebula toast must render its
 * message as TEXT, never HTML. An <img onerror> payload must not execute and
 * must appear verbatim. Pins `toast.ts` using textContent for the message.
 *
 * WHY THIS FILE SCOPES EVERY LOCATOR TO ONE TOAST.
 *
 * A toast is not local to the test that raised it. Magento queues admin messages
 * into the SESSION, every spec in the `chromium` project shares one stored
 * session, and `toast.ts`'s observer adopts whatever it finds into a single
 * `#nebula-toast-container` on the next document that renders. So a save in
 * another spec puts its success message on this page, and a bare
 * `.nebula-toast-message` locator resolved to three elements and failed strict
 * mode — a red that says nothing about XSS and everything about what else was
 * running. Under a loaded suite that happened on one run in seven.
 *
 * The container is emptied before the payload is fired and every assertion is
 * scoped to the toast this test made. Emptying it is safe: the toast is a
 * transient view of a message that has already been consumed from the DOM.
 */
test.describe('Toast XSS hardening', () => {
    test('toast renders message as text, never executes injected HTML', async ({ page }) => {
        await page.goto(env.adminUrl, { waitUntil: 'networkidle' });

        // The Nebula bundle exposes window.nebulaToast(type, message).
        await expect
            .poll(() => page.evaluate(() => typeof (window as { nebulaToast?: unknown }).nebulaToast))
            .toBe('function');

        // Whatever another spec left behind, reported rather than swallowed: if this
        // number is ever surprising, it is the explanation for a strict-mode red here.
        const adopted = await page.evaluate(() => {
            const container = document.getElementById('nebula-toast-container');
            const had = container ? container.children.length : 0;
            container?.replaceChildren();
            return had;
        });
        if (adopted > 0) console.log(`cleared ${adopted} toast(s) adopted from the session`);

        const payload = `<img src=x onerror="window.__xssFired=true">PWNED`;
        await page.evaluate(
            (msg) => (window as unknown as { nebulaToast: (t: string, m: string) => void }).nebulaToast('error', msg),
            payload,
        );

        // `.last()` rather than `.first()`: toast.ts appends, so ours is the newest
        // even if the observer adopted something between the clear and the call.
        const toast = page.locator('#nebula-toast-container .nebula-toast').last();
        await expect(toast).toBeVisible();

        // No <img> was created from the payload (would mean HTML was parsed).
        await expect(toast.locator('img')).toHaveCount(0);

        // The message shows up as literal text.
        await expect(toast.locator('.nebula-toast-message')).toContainText('PWNED');

        // The onerror handler never ran.
        const fired = await page.evaluate(
            () => (window as unknown as { __xssFired?: boolean }).__xssFired === true,
        );
        expect(fired, 'XSS payload executed — toast is rendering HTML!').toBe(false);
    });
});
