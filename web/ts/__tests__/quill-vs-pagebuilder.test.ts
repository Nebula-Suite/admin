/**
 * NA#187: has Quill ever been measured against PageBuilder markup? This is that
 * measurement, pinned as tests so the answer cannot rot.
 *
 * The adapter's protection chain (quill.ts) is: the stored HTML stays the value
 * until a real user edit (D21); `lossyContent` is decided once at load by
 * round-tripping the stored HTML through Quill and comparing; and lossy content
 * opens in the HTML view, where editing loses nothing. Every layer of that chain
 * rests on ONE empirical claim: that Quill's normalisation of PageBuilder markup
 * actually differs from the stored markup, so `lossyContent` fires. If some
 * PageBuilder page round-tripped clean, it would open in the visual editor and
 * the first edit would destroy it with no warning. These tests measure that
 * claim against the markup shapes PageBuilder really stores.
 */
import { beforeAll, describe, expect, it } from 'vitest';
import Quill from 'quill';
import { collapseForCompare } from '../fields/quill-compare';
import {
    renderVisualHtml,
    serializeEditorHtml,
} from '../fields/quill';

/** The shapes measured on the real store (#181/#198 corpus), trimmed to their bones. */
const PB_FIXTURES: Record<string, string> = {
    'text block': '<div data-content-type="text" data-appearance="default"><p>Hello from PageBuilder.</p></div>',
    'heading block': '<h2 data-content-type="heading" data-appearance="default">Lanterns</h2>',
    'image block':
        '<figure data-content-type="image" data-appearance="default">'
        + '<img src="{{media url=wysiwyg/a.jpg}}" alt="Alt"></figure>',
    'row with stylesheet':
        '<style>#html-body [data-pb-style=R1]{justify-content:flex-start;display:flex;flex-direction:column}</style>'
        + '<div data-content-type="row" data-appearance="contained" data-element="main">'
        + '<div data-element="inner" data-pb-style="R1"><div data-content-type="text" data-appearance="default">'
        + '<p>Inside the row.</p></div></div></div>',
    'column line':
        '<div class="pagebuilder-column-group" data-content-type="column-group" data-grid-size="12">'
        + '<div class="pagebuilder-column-line" data-content-type="column-line">'
        + '<div class="pagebuilder-column" data-content-type="column"><p>Left</p></div>'
        + '<div class="pagebuilder-column" data-content-type="column"><p>Right</p></div></div></div>',
};

function roundTripThroughQuill(html: string): string {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const editor = new Quill(host);
    editor.clipboard.dangerouslyPasteHTML(renderVisualHtml(html));
    const result = serializeEditorHtml(editor.root);
    host.remove();

    return result;
}

describe('Quill vs PageBuilder markup (NA#187)', () => {
    beforeAll(() => {
        // Quill measures the DOM; a detached happy-dom body is fine, but the
        // registry needs the default theme resolved once.
        expect(typeof Quill).toBe('function');
    });

    it('serializes embed attributes without invoking the vulnerable semantic HTML exporter', () => {
        const host = document.createElement('div');
        // Detached so the iframe cannot navigate; this checks serialization only.
        const editor = new Quill(host);
        try {
            // CVE-2025-15056: the upstream video html() method interpolates this
            // value into markup. Nebula serializes the DOM, which escapes it.
            const payload = 'https://example.test/video" onmouseover="alert(1)';
            editor.insertEmbed(0, 'video', payload);
            const parsed = document.createElement('div');
            parsed.innerHTML = serializeEditorHtml(editor.root);
            expect(parsed.querySelector('[onmouseover]')).toBeNull();
            expect(parsed.querySelector('iframe')?.getAttribute('src')).toBe(payload);
        } finally {
            host.remove();
        }
    });

    it.each(Object.entries(PB_FIXTURES))(
        'lossyContent fires for a PageBuilder %s, so it opens in the HTML view',
        (_label, stored) => {
            const roundTripped = roundTripThroughQuill(stored);

            // The exact comparison the adapter makes at load. If these were ever
            // equal, the page would open in the visual editor and the first edit
            // would silently normalise the PageBuilder markup away.
            expect(collapseForCompare(roundTripped)).not.toBe(collapseForCompare(stored));
        }
    );

    it('the visual round trip drops the PageBuilder grammar, which is why authority must not transfer on load', () => {
        const stored = PB_FIXTURES['row with stylesheet'] as string;
        const roundTripped = roundTripThroughQuill(stored);

        // Measured magnitude, not assumed: the structural grammar is gone…
        expect(roundTripped).not.toContain('data-content-type');
        expect(roundTripped).not.toContain('data-pb-style');
        expect(roundTripped).not.toContain('<style>');
        // …while the words survive, which is exactly the deceptive half: a page
        // that still reads correctly in the editor and no longer IS PageBuilder.
        expect(roundTripped).toContain('Inside the row.');
    });

    it('a plain paragraph — the innocent case — round-trips clean and may open visually', () => {
        const stored = '<p>Just a paragraph an author typed in Quill itself.</p>';

        expect(collapseForCompare(roundTripThroughQuill(stored))).toBe(collapseForCompare(stored));
    });
});
