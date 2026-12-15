import { afterEach, describe, expect, it, vi } from 'vitest';
import { inertBody, inertText } from '../util/inert-html';
import { collapseForCompare } from '../fields/quill-compare';

/**
 * The pin for the stored-XSS sink the readiness review found: stored HTML was
 * being assigned to a detached element's innerHTML to normalise it, which runs
 * event handlers. Both halves are asserted — the mechanism (no innerHTML setter
 * is ever invoked while parsing) and the outcome (a handler in the payload does
 * not fire, yet the markup is still parsed and comparable).
 */
const PAYLOAD = '<p>hi</p><img src="x" onerror="window.__nebulaPwned = true">';

describe('inert HTML parsing', () => {
    afterEach(() => {
        vi.restoreAllMocks();
        delete (window as unknown as Record<string, unknown>).__nebulaPwned;
    });

    it('never assigns to innerHTML while parsing', () => {
        const setter = vi.spyOn(Element.prototype, 'innerHTML', 'set');

        inertBody(PAYLOAD);
        inertText(PAYLOAD);
        collapseForCompare(PAYLOAD);

        expect(setter).not.toHaveBeenCalled();
    });

    it('parses the markup without running the handler in it', () => {
        const body = inertBody(PAYLOAD);

        expect(body.querySelector('img')?.getAttribute('onerror')).toContain('__nebulaPwned');
        expect((window as unknown as Record<string, unknown>).__nebulaPwned).toBeUndefined();
    });

    it('extracts plain text for a toast', () => {
        expect(inertText('<b>Cannot</b> move <i>here</i>')).toBe('Cannot move here');
    });

    it('still normalises the way the round-trip check relies on', () => {
        // Differs from the round-tripped copy only in what the comparison is
        // meant to ignore: editor chrome, contenteditable stamps, whitespace
        // BETWEEN tags. Whitespace inside a text node is content and must count.
        const stored = '<p class="x"><span class="ql-ui" contenteditable="false"></span>Hello</p>\n\n  <p contenteditable="true">two</p>';
        const roundTripped = '<p class="x">Hello</p><p>two</p>';

        expect(collapseForCompare(stored)).toBe(collapseForCompare(roundTripped));
    });
});
