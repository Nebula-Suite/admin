import { describe, expect, it } from 'vitest';
import { splitTemplateContent, joinTemplateContent } from '../email/templateContent';

const HEADER = '{{template config_path="design/email/header_template"}}';
const FOOTER = '{{template config_path="design/email/footer_template"}}';

describe('splitTemplateContent', () => {
    it('carves the middle content out from between the header/footer includes', () => {
        const src = `${HEADER}\n<table><tr><td>Hello {{var name}}</td></tr></table>\n${FOOTER}`;
        const parts = splitTemplateContent(src);

        expect(parts.before).toBe(`${HEADER}`);
        expect(parts.content).toBe('\n<table><tr><td>Hello {{var name}}</td></tr></table>\n');
        expect(parts.after).toBe(`${FOOTER}`);
    });

    it('keeps the header/footer include directives verbatim in before/after', () => {
        const src = `pre ${HEADER} MIDDLE ${FOOTER} post`;
        const parts = splitTemplateContent(src);
        expect(parts.before).toContain(HEADER);
        expect(parts.after).toContain(FOOTER);
        expect(parts.content).toBe(' MIDDLE ');
    });

    it('treats a body with no header/footer wrap as all content', () => {
        const src = '<p>Just a simple {{trans "message"}}</p>';
        const parts = splitTemplateContent(src);
        expect(parts).toEqual({ before: '', content: src, after: '' });
    });

    // Partial chrome (the decompose data-loss fix): a lone include must be
    // carved OUT of the editable content, never handed to the content editor.
    it('header-only: carves the include into before, everything after it is content', () => {
        const src = `${HEADER}\n<p>Body only</p>`;
        const parts = splitTemplateContent(src);
        expect(parts.before).toBe(HEADER);
        expect(parts.content).toBe('\n<p>Body only</p>');
        expect(parts.after).toBe('');
    });

    it('footer-only: carves the include into after, everything before it is content', () => {
        const src = `<table><tr><td><p>Hi</p></td></tr></table>\n${FOOTER}`;
        const parts = splitTemplateContent(src);
        expect(parts.before).toBe('');
        expect(parts.content).toBe('<table><tr><td><p>Hi</p></td></tr></table>\n');
        expect(parts.after).toBe(FOOTER);
    });

    it('footer-only with trailing text keeps the tail inside after, verbatim', () => {
        const src = `<p>Body</p>\n${FOOTER}\n<!-- tail -->`;
        const parts = splitTemplateContent(src);
        expect(parts.content).toBe('<p>Body</p>\n');
        expect(parts.after).toBe(`${FOOTER}\n<!-- tail -->`);
    });

    // Out of order: a footer BEFORE the header is not a wrap marker. It stays
    // verbatim inside `before` (everything up to & incl. the header include),
    // still protected from the content editor — content is what FOLLOWS the
    // header. (Previously this fell back to all-content, handing BOTH includes
    // to the editor to mangle.)
    it('a footer preceding the header is protected inside before, not treated as a marker', () => {
        const src = `${FOOTER} ... ${HEADER}<p>tail</p>`;
        const parts = splitTemplateContent(src);
        expect(parts.before).toBe(`${FOOTER} ... ${HEADER}`);
        expect(parts.content).toBe('<p>tail</p>');
        expect(parts.after).toBe('');
    });

    it('tolerates single quotes and extra whitespace in the include', () => {
        const h = "{{template  config_path='design/email/header_template' }}";
        const f = "{{template  config_path='design/email/footer_template' }}";
        const parts = splitTemplateContent(`${h}BODY${f}`);
        expect(parts.content).toBe('BODY');
    });

    it("tolerates whitespace around = in config_path (Magento's Tokenizer accepts it)", () => {
        const h = '{{ template config_path = "design/email/header_template" }}';
        const f = '{{ template config_path = "design/email/footer_template" }}';
        const parts = splitTemplateContent(`${h}BODY${f}`);
        expect(parts.before).toBe(h);
        expect(parts.content).toBe('BODY');
        expect(parts.after).toBe(f);
    });
});

describe('join round-trips split (never drops content)', () => {
    const cases = [
        `${HEADER}\nbody\n${FOOTER}`,
        '<p>no wrap here</p>',
        `${HEADER}${FOOTER}`, // empty middle
        `lead ${HEADER} mid ${FOOTER} trail`,
        '',
        // Partial-chrome shapes: identity must hold for EVERY input shape.
        `${HEADER}\n<p>header only</p>`,
        `<p>footer only</p>\n${FOOTER}`,
        `${FOOTER} out of order ${HEADER}`,
        `${FOOTER}`,
        `${HEADER}`,
        `x${FOOTER}y${FOOTER}z`, // duplicate footers: first (post-header-scan) wins
    ];
    for (const src of cases) {
        it(`join(split(x), x.content) === x for ${JSON.stringify(src).slice(0, 40)}`, () => {
            const parts = splitTemplateContent(src);
            expect(joinTemplateContent(parts, parts.content)).toBe(src);
        });
    }

    it('splices edited middle content back while preserving the includes', () => {
        const src = `${HEADER}\n<p>old</p>\n${FOOTER}`;
        const parts = splitTemplateContent(src);
        const rebuilt = joinTemplateContent(parts, '\n<p>new visual edit</p>\n');
        expect(rebuilt).toBe(`${HEADER}\n<p>new visual edit</p>\n${FOOTER}`);
        expect(rebuilt).toContain(HEADER);
        expect(rebuilt).toContain(FOOTER);
    });

    it('splices an edited footer-only middle back without touching the footer include', () => {
        const src = `<p>old</p>\n${FOOTER}`;
        const parts = splitTemplateContent(src);
        expect(joinTemplateContent(parts, '<p>new</p>\n')).toBe(`<p>new</p>\n${FOOTER}`);
    });
});
