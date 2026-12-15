const URL_DIRECTIVE = /{{(media|store|view)\s+url=(?:"([^"]*)"|'([^']*)'|([^\s}"']+))\s*}}/g;
const TOKEN = /#nebula-directive-(\d+)(?!\d)/g;
const SRC_BEFORE = /\bsrc\s*=\s*["']?$/i;

interface DirectiveToken {
    /** The directive exactly as stored. */
    directive: string;
    /** Resolved media URL the token follows, attribute-escaped as the DOM serializes it. */
    prefix: string;
}

let mediaBaseUrl = '';
const tokens = new Map<number, DirectiveToken>();
let nextToken = 0;

/**
 * Sets the absolute media base URL (with trailing slash) that `{{media}}` directives resolve against.
 *
 * @param url Media base URL from the field config, empty when unknown.
 */
export function setMediaBaseUrl(url: string): void {
    mediaBaseUrl = url !== '' && !url.endsWith('/') ? url + '/' : url;
}

/**
 * Escapes a value the way `outerHTML` writes it inside a double-quoted attribute.
 *
 * @param value Attribute value.
 * @returns Escaped value.
 */
function escapeAttribute(value: string): string {
    return value.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/ /g, '&nbsp;');
}

/**
 * @param value Text to use literally in a RegExp.
 * @returns Escaped pattern.
 */
function escapeRegExp(value: string): string {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * Whether `index` sits inside a tag, where a directive's own quotes would end the attribute.
 *
 * @param html Stored HTML.
 * @param index Offset of the directive.
 * @returns True inside a tag.
 */
function insideTag(html: string, index: number): boolean {
    return html.lastIndexOf('<', index) > html.lastIndexOf('>', index);
}

/**
 * Makes stored `{{media}}`, `{{store}}` and `{{view}}` URL directives safe for the editor DOM.
 * A directive inside a tag becomes a `#nebula-directive-N` token that remembers its exact text, so
 * {@link directivesFromEditorHtml} puts it back byte for byte. In a `src` the token follows the
 * resolved media URL, so the image displays. Directives in text are left alone.
 *
 * @param html Stored HTML.
 * @returns HTML for the editor.
 */
export function directivesToEditorHtml(html: string): string {
    return html.replace(
        URL_DIRECTIVE,
        (directive: string, name: string, double: string | undefined, single: string | undefined,
            bare: string | undefined, offset: number): string => {
            if (!insideTag(html, offset)) {
                return directive;
            }

            const id = nextToken++;
            const path = double ?? single ?? bare ?? '';
            const resolved = name === 'media' && mediaBaseUrl !== '' && SRC_BEFORE.test(html.slice(0, offset))
                ? mediaBaseUrl + path.replace(/^\/+/, '')
                : '';

            tokens.set(id, { directive, prefix: escapeAttribute(resolved) });

            return resolved + '#nebula-directive-' + id;
        },
    );
}

/**
 * Reverses {@link directivesToEditorHtml} on serialized editor HTML, and turns a plain media URL
 * in a `src` or `href` (an image or link inserted in the editor) into a `{{media}}` directive.
 *
 * @param html Serialized editor HTML.
 * @returns HTML with URL directives restored.
 */
export function directivesFromEditorHtml(html: string): string {
    let restored = '';
    let last = 0;

    for (const match of html.matchAll(TOKEN)) {
        const entry = tokens.get(Number(match[1]));

        if (entry === undefined || match.index < last) {
            continue;
        }

        const head = html.slice(last, match.index);
        const cut = entry.prefix !== '' && head.endsWith(entry.prefix)
            ? head.length - entry.prefix.length
            : head.length;

        restored += head.slice(0, cut) + entry.directive;
        last = match.index + match[0].length;
    }

    restored += html.slice(last);

    if (mediaBaseUrl === '') {
        return restored;
    }

    const pattern = new RegExp('\\b(src|href)="' + escapeRegExp(mediaBaseUrl) + '([^"#]*)"', 'g');

    return restored.replace(pattern, (_match: string, attribute: string, path: string) =>
        attribute + '="{{media url="' + path.replace(/&amp;/g, '&') + '"}}"');
}
