/**
 * What the email Visual tab may hand back as template source.
 *
 * Quill keeps its own document model and drops whatever does not fit it: tables with content,
 * wrappers, classes on paragraphs, line breaks between blocks. So a template is only editable
 * when the untouched editor rebuilds its source byte for byte.
 */
import { serializeEmailBody } from './emailTokenModel';

const EMPTY_DOCUMENT = '<p><br></p>';
const QUILL_LINK_ATTRIBUTES = 'rel="noopener noreferrer" target="_blank"';

/** A template body without the whitespace around it, which Quill never keeps. */
export interface FramedSource {
    lead: string;
    body: string;
    trail: string;
}

/**
 * Split off the surrounding whitespace. `lead + body + trail` is always the input.
 *
 * @param source The template body.
 * @returns The three parts.
 */
export function frameSource(source: string): FramedSource {
    const body = source.trim();
    const start = body === '' ? source.length : source.indexOf(body);

    return { lead: source.slice(0, start), body, trail: source.slice(start + body.length) };
}

/** Quill stores every list as `<ol>` with the kind on each item. Mail clients need the real tag. */
function restoreLists(root: HTMLElement): void {
    root.querySelectorAll('ol').forEach((list) => {
        const items = Array.from(list.children);
        const isKnown = (item: Element): boolean =>
            ['ordered', 'bullet'].includes(item.getAttribute('data-list') ?? '');
        if (items.length === 0 || !items.every(isKnown)) {
            return;
        }

        let run: HTMLElement | null = null;
        items.forEach((item) => {
            const tag = item.getAttribute('data-list') === 'bullet' ? 'ul' : 'ol';
            if (run?.localName !== tag) {
                run = document.createElement(tag);
                list.before(run);
            }
            item.removeAttribute('data-list');
            run.append(item);
        });
        list.remove();
    });
}

/**
 * Write Quill's document as template source.
 *
 * @param root The editor root. It is not changed.
 * @param framed The source the editor was loaded with.
 * @returns The template body, with its original surrounding whitespace.
 */
export function rebuildSource(root: HTMLElement, framed: FramedSource): string {
    const copy = root.cloneNode(true) as HTMLElement;
    copy.querySelectorAll('.ql-ui').forEach((element) => element.remove());
    restoreLists(copy);
    if (!framed.body.includes(QUILL_LINK_ATTRIBUTES)) {
        copy.querySelectorAll('a[href]').forEach((link) => {
            link.removeAttribute('rel');
            link.removeAttribute('target');
        });
    }

    const body = serializeEmailBody(copy, { verbatimTrans: true });
    const isEmpty = body === EMPTY_DOCUMENT && framed.body !== EMPTY_DOCUMENT;

    return framed.lead + (isEmpty ? '' : body) + framed.trail;
}
