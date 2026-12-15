import { describe, it, expect } from 'vitest';
import { isCssPayload } from '../email/emailCssPayload';

/**
 * The classifier that decides whether a rendered `{{css}}` response is a real
 * stylesheet or the preview endpoint's HTML error/guidance card. It is pinned
 * here because a misclassification is INVISIBLE at runtime by design: the
 * true-to-email canvas fails silently, so a false negative takes the whole
 * feature dark for a store with no error, no log, and nothing on screen.
 */
describe('isCssPayload', () => {
    it('rejects a payload that starts with markup (the endpoint error card)', () => {
        expect(isCssPayload('<div class="nebula-email-preview-error">Could not render.</div>')).toBe(false);
    });

    it('rejects markup behind leading whitespace', () => {
        expect(isCssPayload('\n  <!DOCTYPE html><html><body>nope</body></html>')).toBe(false);
    });

    it('accepts css whose COMMENT mentions markup', () => {
        // The regression this test exists for: an unanchored "contains markup"
        // test threw the entire stylesheet away over a comment.
        expect(isCssPayload('/* mirrors <!--[if mso]><table><![endif]--> */\nbody { color: #333; }')).toBe(true);
    });

    it('accepts css carrying a raw inline-SVG data URI', () => {
        expect(
            isCssPayload('.icon { background: url("data:image/svg+xml,<svg xmlns=\'http://www.w3.org/2000/svg\'/>"); }'),
        ).toBe(true);
    });

    it('accepts an ordinary stylesheet, at-rules and leading whitespace included', () => {
        expect(isCssPayload('html { font-size: 62.5%; }')).toBe(true);
        expect(isCssPayload('\n\n@media only screen and (max-width: 639px) { body { width: 100%; } }')).toBe(true);
        // A media-query range is `<` in a declaration, never at the start.
        expect(isCssPayload('@media (400px <= width <= 700px) { p { margin: 0 } }')).toBe(true);
    });

    it('rejects an empty or whitespace-only payload (nothing to inject)', () => {
        expect(isCssPayload('')).toBe(false);
        expect(isCssPayload('   \n\t  ')).toBe(false);
    });
});
