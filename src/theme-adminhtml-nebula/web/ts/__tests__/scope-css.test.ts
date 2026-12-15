import { describe, it, expect } from 'vitest';
import { scopeCss } from '../email/scopeCss';

const SCOPE = '.nebula-email-canvas .ql-editor';

describe('scopeCss', () => {
    it('maps html/body/:root to the scope root itself', () => {
        const out = scopeCss('html { font-size: 62.5%; } body { color: #333; }', SCOPE);
        expect(out).toContain(`${SCOPE} { font-size: 62.5%; }`);
        expect(out).toContain(`${SCOPE} { color: #333; }`);
        // No leaked bare html/body selector.
        expect(out).not.toMatch(/(^|[^-])\bhtml\s*\{/);
    });

    it('prefixes ordinary and descendant selectors', () => {
        const out = scopeCss('p { margin: 0 } body p { color: red } .button { display: block }', SCOPE);
        expect(out).toContain(`${SCOPE} p { margin: 0 }`);
        expect(out).toContain(`${SCOPE} p { color: red }`); // body p -> scope p
        expect(out).toContain(`${SCOPE} .button { display: block }`);
    });

    it('prefixes each selector in a comma list, not just the first', () => {
        const out = scopeCss('h1, h2, h3 { font-weight: 700 }', SCOPE);
        expect(out).toContain(`${SCOPE} h1, ${SCOPE} h2, ${SCOPE} h3 { font-weight: 700 }`);
    });

    it('does not split commas inside :not()/[attr]', () => {
        const out = scopeCss('a:not(.x, .y) { color: blue }', SCOPE);
        expect(out).toContain(`${SCOPE} a:not(.x, .y) { color: blue }`);
    });

    it('recurses into @media and prefixes its inner selectors', () => {
        const out = scopeCss('@media (max-width: 600px) { p { font-size: 12px } }', SCOPE);
        expect(out).toContain('@media (max-width: 600px)');
        expect(out).toContain(`${SCOPE} p { font-size: 12px }`);
    });

    it('emits @font-face / @keyframes verbatim (no selector to scope)', () => {
        const css = '@font-face { font-family: X; src: url(x.woff2) }';
        expect(scopeCss(css, SCOPE)).toContain('@font-face {');
        expect(scopeCss(css, SCOPE)).not.toContain(`${SCOPE} @font-face`);
        const kf = '@keyframes spin { from { opacity: 0 } to { opacity: 1 } }';
        expect(scopeCss(kf, SCOPE)).toContain('@keyframes spin {');
    });

    it('drops @import / @charset (no external loads)', () => {
        const out = scopeCss('@import url("x.css"); @charset "utf-8"; p { color: red }', SCOPE);
        expect(out).not.toContain('@import');
        expect(out).not.toContain('@charset');
        expect(out).toContain(`${SCOPE} p { color: red }`);
    });

    it('strips comments', () => {
        expect(scopeCss('/* c */ p { color: red }', SCOPE)).not.toContain('/*');
    });
});
