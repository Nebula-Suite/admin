import { inertBody } from '../util/inert-html';

/**
 * Normalise HTML for a "did this survive the round-trip" comparison.
 *
 * Collapses whitespace and drops it between tags, because Quill re-indents and
 * re-wraps freely and that is not markup being lost. Also removes the editor
 * chrome that serialisation strips, so *cleaning junk out* of stored content
 * does not read as losing something — a page saved by an older build carries
 * `ql-ui` spans, and removing them is an improvement, not a warning.
 *
 * Parsed through {@link inertBody}: the input is stored catalog/CMS HTML, i.e.
 * anything any admin (or an import) ever saved, and this runs on every field
 * mount. A live `innerHTML` here would execute it.
 */
export function collapseForCompare(html: string): string {
    const scratch = inertBody(html);
    scratch.querySelectorAll('.ql-ui').forEach((element) => element.remove());
    scratch.querySelectorAll('[contenteditable]').forEach((element) => element.removeAttribute('contenteditable'));

    return scratch.innerHTML
        .replace(/\s+/g, ' ')
        .replace(/>\s+</g, '><')
        .trim();
}
