import { beforeEach, describe, expect, it } from 'vitest';
import { renderVisualHtml, serializeEditorHtml } from '../fields/quill';
import { directivesFromEditorHtml, directivesToEditorHtml, setMediaBaseUrl } from '../fields/quill-media';

const BASE = 'https://shop.test/media/';

function roundTrip(stored: string): string {
    const root = document.createElement('div');
    root.innerHTML = renderVisualHtml(stored);

    return serializeEditorHtml(root);
}

describe('quill media directives', () => {
    beforeEach(() => setMediaBaseUrl(BASE));

    it.each([
        ['double quotes', '{{media url="wysiwyg/a.webp"}}'],
        ['single quotes', "{{media url='wysiwyg/a.webp'}}"],
        ['no quotes', '{{media url=wysiwyg/a.webp}}'],
        ['a leading slash', '{{media url="/wysiwyg/a.webp"}}'],
    ])('shows a src with %s as the real image URL', (_name, directive) => {
        const root = document.createElement('div');
        root.innerHTML = directivesToEditorHtml('<img src="' + directive + '">');
        const src = root.querySelector('img')?.getAttribute('src') ?? '';

        expect(src.startsWith(BASE + 'wysiwyg/a.webp#')).toBe(true);
    });

    it.each([
        ['double quotes in src', '<p><img src="{{media url="wysiwyg/a.webp"}}" alt=""></p>'],
        ['single quotes in src', '<p><img src="{{media url=\'wysiwyg/a.webp\'}}" alt=""></p>'],
        ['no quotes in src', '<p><img src="{{media url=wysiwyg/a.webp}}" alt=""></p>'],
        ['a leading slash in src', '<p><img src="{{media url="/wysiwyg/a.webp"}}" alt=""></p>'],
        ['an ampersand in src', '<p><img src="{{media url="wysiwyg/a b&c.webp"}}" alt=""></p>'],
        ['extra spaces in src', '<p><img src="{{media  url="wysiwyg/a.webp" }}" alt=""></p>'],
        ['a style background', '<div style="background-image: url({{media url="wysiwyg/a.webp"}})"><p>Hi</p></div>'],
        ['an href', '<p><a href="{{media url="files/a.pdf"}}">PDF</a></p>'],
        ['text', '<p>{{media url="wysiwyg/a.webp"}}</p>'],
        ['single quoted text', "<p>{{media url='wysiwyg/a.webp'}}</p>"],
        ['two copies of one image', '<p><img src="{{media url="a.webp"}}" alt=""><img src="{{media url=a.webp}}" alt=""></p>'],
    ])('returns %s unedited byte for byte', (_name, stored) => {
        expect(roundTrip(stored)).toBe(stored);
    });

    it('keeps the img src intact in the DOM', () => {
        const root = document.createElement('div');
        root.innerHTML = renderVisualHtml('<img src="{{media url="wysiwyg/a.webp"}}" alt="" width="1200" height="400">');
        const img = root.querySelector('img');

        expect(img?.getAttribute('src')).toMatch(/^https:\/\/shop\.test\/media\/wysiwyg\/a\.webp#nebula-directive-\d+$/);
        expect(img?.getAttribute('width')).toBe('1200');
    });

    it('returns unedited content byte for byte', () => {
        const stored = '<p><img src="{{media url="wysiwyg/a.webp"}}" alt="" width="1200" height="400"></p>';

        expect(roundTrip(stored)).toBe(stored);
    });

    it('stores a newly inserted media URL as a directive', () => {
        const root = document.createElement('div');
        root.innerHTML = '<p><img src="' + BASE + 'wysiwyg/new.jpg" alt=""></p>';

        expect(serializeEditorHtml(root)).toBe('<p><img src="{{media url="wysiwyg/new.jpg"}}" alt=""></p>');
    });

    it('leaves media URLs from another host alone', () => {
        const html = '<img src="https://cdn.test/media/x.jpg">';

        expect(directivesFromEditorHtml(html)).toBe(html);
    });

    it('round trips store and view directives in href', () => {
        const stored = '<p><a href="{{store url="contact"}}">Contact</a> <a href="{{view url="x.pdf"}}">PDF</a></p>';

        expect(roundTrip(stored)).toBe(stored);
    });

    it('does not touch media directives when the base URL is unknown', () => {
        setMediaBaseUrl('');
        const stored = '<p><img src="{{media url="wysiwyg/a.webp"}}" alt=""></p>';

        expect(roundTrip(stored)).toBe(stored);
    });
});
