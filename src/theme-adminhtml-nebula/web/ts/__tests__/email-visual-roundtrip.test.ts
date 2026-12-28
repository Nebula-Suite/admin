import { readFileSync, readdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Quill from 'quill';

import { joinTemplateContent, splitTemplateContent } from '../email/templateContent';
import { createEmailQuill } from '../fields/emailTokenBlots';
import type { EmailQuillController } from '../fields/emailTokenBlots';
import { tokenizeEmailBody } from '../fields/emailTokenModel';

const FIXTURES = resolve(__dirname, 'fixtures/magento-email');

interface Mounted {
    controller: EmailQuillController;
    quill: Quill;
    onChange: ReturnType<typeof vi.fn>;
}

function mount(source: string): Mounted {
    const host = document.createElement('div');
    document.body.append(host);
    const onChange = vi.fn();
    const controller = createEmailQuill(host, source, onChange);

    return { controller, quill: Quill.find(host) as Quill, onChange };
}

afterEach(() => {
    document.body.replaceChildren();
});

/** Sources Visual can edit, with the source expected after typing "X" at the start. */
const EDITABLE: [string, string, string][] = [
    ['a paragraph', '<p>Hello</p>', '<p>XHello</p>'],
    [
        'a directive in a link',
        `<p>Go <a href="{{var this.getUrl($store,'customer/account/',[_nosid:1])}}">here</a></p>`,
        `<p>XGo <a href="{{var this.getUrl($store,'customer/account/',[_nosid:1])}}">here</a></p>`,
    ],
    ['a bullet list', '<p>a</p><ul><li>b</li><li>c</li></ul>', '<p>Xa</p><ul><li>b</li><li>c</li></ul>'],
    ['an ordered list', '<p>a</p><ol><li>b</li></ol>', '<p>Xa</p><ol><li>b</li></ol>'],
    ['lists of both kinds', '<p>a</p><ul><li>b</li></ul><ol><li>c</li></ol>', '<p>Xa</p><ul><li>b</li></ul><ol><li>c</li></ol>'],
    ['whitespace around the body', '\n\n<p>a</p>\n', '\n\n<p>Xa</p>\n'],
    [
        'a link that opens a new window',
        '<p>a <a href="https://example.com" rel="noopener noreferrer" target="_blank">b</a></p>',
        '<p>Xa <a href="https://example.com" rel="noopener noreferrer" target="_blank">b</a></p>',
    ],
    [
        'a single quoted trans over several lines',
        `<p>a {{trans\n  'Hi <b>%name</b>'\n  name=$customer.name\n|raw}}</p>`,
        `<p>Xa {{trans\n  'Hi <b>%name</b>'\n  name=$customer.name\n|raw}}</p>`,
    ],
    [
        'conditions inside a paragraph',
        '<p>a {{if x}}b{{else}}c{{/if}}{{depend y}}{{var y|escape|nl2br}}{{/depend}}</p>',
        '<p>Xa {{if x}}b{{else}}c{{/if}}{{depend y}}{{var y|escape|nl2br}}{{/depend}}</p>',
    ],
    [
        'a layout block',
        '<p>a</p>{{layout handle="sales_email_order_items" order_id=$order_id}}',
        '<p>Xa</p>{{layout handle="sales_email_order_items" order_id=$order_id}}',
    ],
];

const READ_ONLY: [string, string][] = [
    ['a table', '<table><tr><td>a {{var b}}</td></tr></table>'],
    ['a class on a paragraph', '<p class="greeting">a</p>'],
    ['line breaks between blocks', '<p>a</p>\n<p>b</p>'],
    ['a condition around a block', '{{depend a}}<p>b</p>{{/depend}}'],
    ['a condition between table rows', '<table>{{if a}}<tr><td>b</td></tr>{{/if}}</table>'],
    ['a comment', '<p>a</p><!-- {{var b}} --><p>c</p>'],
    ['a style block', '<style>{{css file="css/email.css"}}</style><p>a</p>'],
    ['a directive as an attribute', '<p><img {{if a}}width="{{var a}}"{{/if}} src="{{var b}}"></p>'],
    ['the same quotes in a directive and its attribute', '<p><a href="{{store url="contact"}}">a</a></p>'],
    ['a wrapper', '<div style="color:red"><p>a</p></div>'],
    ['inlinecss', '{{inlinecss file="css/email-inline.css"}}<p>a</p>'],
];

describe('source the Visual tab can rebuild', () => {
    it.each(EDITABLE)('%s: only the edited text changes', (_name, source, edited) => {
        const { controller, quill, onChange } = mount(source);

        expect(controller.isReadOnly()).toBe(false);
        expect(controller.getHtml()).toBe(source);
        expect(onChange).not.toHaveBeenCalled();

        quill.insertText(0, 'X', 'user');

        expect(onChange).toHaveBeenLastCalledWith(edited);
    });

    it('starts empty and editable', () => {
        const { controller, quill, onChange } = mount('');

        expect(controller.isReadOnly()).toBe(false);
        expect(controller.getHtml()).toBe('');

        quill.insertText(0, 'X', 'user');

        expect(onChange).toHaveBeenLastCalledWith('<p>X</p>');
    });
});

describe('source the Visual tab cannot rebuild', () => {
    it.each(READ_ONLY)('%s: read only and untouched', (_name, source) => {
        const { controller, quill, onChange } = mount(source);

        expect(controller.isReadOnly()).toBe(true);
        expect(quill.isEnabled()).toBe(false);

        quill.insertText(0, 'X', 'user');

        expect(onChange).not.toHaveBeenCalled();
        expect(controller.getHtml()).toBe(source);
    });

    it('follows the source when the tab is opened again', () => {
        const { controller, quill } = mount('<table><tr><td>a</td></tr></table>');

        controller.setHtml('<p>a</p>');
        expect(controller.isReadOnly()).toBe(false);
        expect(quill.isEnabled()).toBe(true);

        controller.setHtml('<p class="b">a</p>');
        expect(controller.isReadOnly()).toBe(true);
        expect(quill.isEnabled()).toBe(false);
    });
});

describe('directives inside markup', () => {
    it.each([
        '<a href="{{var url}}">',
        "<a href='{{var url}}'>",
        '<img {{if a}}width="{{var a}}"{{/if}}>',
        '<!-- {{var a}} -->',
    ])('%s gets no token', (source) => {
        expect(tokenizeEmailBody(source)).toBe(source);
    });

    it('keeps the tokens after the tag', () => {
        expect(tokenizeEmailBody('<a title="1 > 0" href="{{var url}}">{{var name}}</a>')).toContain('data-src="{{var name}}"');
        expect(tokenizeEmailBody('1 < 2 {{var name}}')).toContain('data-src="{{var name}}"');
    });
});

/** Every default email template of the Magento install in MAGENTO_ROOT, when it is set. */
function installedTemplates(): string[] {
    const root = process.env['MAGENTO_ROOT'];
    if (!root) {
        return [];
    }
    const vendor = resolve(root, 'vendor/magento');

    return readdirSync(vendor).flatMap((module) =>
        ['frontend', 'adminhtml'].flatMap((area) => {
            const directory = resolve(vendor, module, 'view', area, 'email');
            try {
                return readdirSync(directory).filter((file) => file.endsWith('.html')).map((file) => resolve(directory, file));
            } catch {
                return [];
            }
        }));
}

describe('Magento default templates', () => {
    const files = [...readdirSync(FIXTURES).map((file) => resolve(FIXTURES, file)), ...installedTemplates()];

    it.each(files)('%s is unchanged after opening, an attempted edit and a save', (file) => {
        const source = readFileSync(file, 'utf8');
        const parts = splitTemplateContent(source);
        const { controller, quill, onChange } = mount(parts.content);

        expect(joinTemplateContent(parts, controller.getHtml())).toBe(source);
        expect(onChange).not.toHaveBeenCalled();

        if (controller.isReadOnly()) {
            quill.insertText(0, 'X', 'user');
            expect(onChange).not.toHaveBeenCalled();
            expect(joinTemplateContent(parts, controller.getHtml())).toBe(source);
        }
    });
});
