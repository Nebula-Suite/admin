/**
 * Quill keeps every list as one flat `<ol>`, with the kind in `data-list` and the depth in a
 * `ql-indent-N` class. Outside the editor that renders as one numbered list.
 */

const KINDS = ['ordered', 'bullet'];
const INDENT = /^ql-indent-(\d+)$/;

/** A list being rebuilt; its position in the stack is its depth. */
interface OpenList {
    list: HTMLElement;
    tag: 'ol' | 'ul';
}

/** Read the depth of an item and drop the class that carried it. */
function takeDepth(item: Element): number {
    let depth = 0;
    Array.from(item.classList).forEach((name) => {
        const match = INDENT.exec(name);
        if (match) {
            depth = Number(match[1]);
            item.classList.remove(name);
        }
    });
    if (item.getAttribute('class') === '') {
        item.removeAttribute('class');
    }

    return depth;
}

/**
 * Turn Quill's lists into real `<ul>` and `<ol>`, nested by depth. A list holding anything
 * other than ordered and bullet items is left as it is.
 *
 * @param root The element to change in place.
 */
export function restoreLists(root: ParentNode): void {
    root.querySelectorAll('ol').forEach((source) => {
        const items = Array.from(source.children);
        const isKnown = (item: Element): boolean =>
            item.localName === 'li' && KINDS.includes(item.getAttribute('data-list') ?? '');
        if (items.length === 0 || !items.every(isKnown)) {
            return;
        }

        const open: OpenList[] = [];
        items.forEach((item) => {
            const tag = item.getAttribute('data-list') === 'bullet' ? 'ul' : 'ol';
            const depth = Math.min(takeDepth(item), open.length);
            item.removeAttribute('data-list');
            open.length = Math.min(open.length, depth + 1);

            if (open[depth]?.tag !== tag) {
                const list = source.ownerDocument.createElement(tag);
                const parentItem = open[depth - 1]?.list.lastElementChild;
                if (parentItem) {
                    parentItem.append(list);
                } else {
                    source.before(list);
                }
                open[depth] = { list, tag };
            }
            open[depth].list.append(item);
        });
        source.remove();
    });
}

/**
 * Repair stored HTML that was saved with Quill's own list markup. Everything else is only
 * re-serialized by the browser, and only when such a list is present.
 *
 * @param html The stored value.
 * @returns The value with real lists.
 */
export function repairStoredLists(html: string): string {
    if (!/<li\b[^>]*\sdata-list=/i.test(html)) {
        return html;
    }

    // Directives hold quotes inside attribute values, which an HTML parser would cut apart.
    const directives: string[] = [];
    const template = document.createElement('template');
    template.innerHTML = html.replace(/\{\{[\s\S]*?\}\}/g, (directive) =>
        `__nebula_directive_${directives.push(directive) - 1}__`);
    template.content.querySelectorAll('.ql-ui').forEach((element) => element.remove());
    restoreLists(template.content);

    return template.innerHTML.replace(/__nebula_directive_(\d+)__/g, (_, index: string) => directives[Number(index)] ?? '');
}
