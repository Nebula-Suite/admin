// ts/fields/emailTokenBlots.ts
//
// Quill blots for the email Visual tab: register each `data-token` element as a blot
// so Quill preserves it through paste + edits, then a factory that renders/serializes
// with the pure model in `emailTokenModel.ts`. Patterned on `NebulaDirectiveBlot`
// (`./quill.ts`) — an EmbedBlot subclass matched by a REGISTERED CLASS.
//
// Why a class per blot: Quill's Parchment registry resolves a pasted element to a blot
// by class first, then tagName — `data-*` is never consulted. Six span-tagged blots with
// no class all collapse onto `tags['SPAN']` (last registration wins) and every token
// renders as the same wrong chip; `trans` loses its children entirely. Each blot therefore
// carries its own class from `EMAIL_TOKEN_CLASS`, which `tokenizeEmailBody` emits verbatim.
// Because every blot now has a class, Parchment never overwrites `tags['SPAN']`/`['DIV']`,
// so registering these on the shared Quill class does not disturb the CMS editor.
import Quill from 'quill';
import type Embed from 'quill/blots/embed';

import type { NebulaQuillController } from './quill';
import { buildSimpleToolbar, guardQuillSelection, swapEditorHtml } from './quill';
import {
    tokenizeEmailBody,
    serializeEmailBody,
    renderTransInner,
    EMAIL_TOKEN_CLASS,
} from './emailTokenModel';

const EmbedBlot = Quill.import('blots/embed') as typeof Embed;
const BlockEmbedBlot = Quill.import('blots/block/embed') as typeof Embed;

let registered = false;

/**
 * Register one atomic token blot. `base` is the inline `Embed` for span chips or the
 * block `BlockEmbed` for the block card (a block-level `<div>` that will host an
 * iframe preview). The blot round-trips every attribute (so `data-src`/`data-token`
 * survive for `serializeEmailBody`) and rebuilds its visible content via `build`.
 */
function makeEmbed(
    base: typeof Embed,
    blotName: string,
    tokenValue: string,
    tag: 'span' | 'div',
    className: string,
    build: (n: HTMLElement, v: Record<string, string>) => void,
): void {
    class Blot extends base {
        static override create(v: Record<string, string>): HTMLElement {
            const n = super.create() as HTMLElement;
            n.setAttribute('contenteditable', 'false');
            n.dataset.token = tokenValue;
            Object.entries(v).forEach(([k, val]) => {
                if (val != null && k !== 'class') {
                    n.setAttribute(k, val);
                }
            });
            n.classList.add(className);
            build(n, v);
            return n;
        }

        static override value(n: HTMLElement): Record<string, string> {
            const v: Record<string, string> = {};
            for (const a of Array.from(n.attributes)) {
                v[a.name] = a.value;
            }
            return v;
        }
    }

    (Blot as { blotName?: string }).blotName = blotName;
    (Blot as { tagName?: string }).tagName = tag;
    (Blot as { className?: string }).className = className;
    Quill.register(Blot, true);
}

/**
 * Registers the email token blots on the shared Quill class (idempotent). Must run before
 * any `createEmailQuill` editor is constructed. `trans` is an atomic embed here (edited via
 * the Visual tab's popup); the earlier inline-format design could not survive Quill's paste
 * matcher for a no-bindings `{{trans}}`.
 */
export function registerEmailTokenBlots(): void {
    if (registered) {
        return;
    }

    makeEmbed(EmbedBlot, 'email-trans', 'trans', 'span', EMAIL_TOKEN_CLASS.trans, (n, v) => {
        n.innerHTML = renderTransInner(v['data-text'] ?? n.textContent ?? '');
    });
    makeEmbed(EmbedBlot, 'email-ph', 'ph', 'span', EMAIL_TOKEN_CLASS.ph, (n, v) => {
        n.textContent = v['data-ph'] ?? '';
    });
    makeEmbed(EmbedBlot, 'email-token', 'var', 'span', EMAIL_TOKEN_CLASS.token, (n, v) => {
        n.textContent = v['data-code'] ?? v['data-token'] ?? '';
    });
    makeEmbed(BlockEmbedBlot, 'email-block', 'block', 'div', EMAIL_TOKEN_CLASS.block, (n, v) => {
        n.dataset.label = v['data-label'] ?? 'block';
    });
    makeEmbed(EmbedBlot, 'email-region-open', 'region-open', 'span', EMAIL_TOKEN_CLASS['region-open'], (n, v) => {
        n.textContent = (v['data-region'] === 'for' ? 'for ' : 'if ') + (v['data-cond'] ?? '');
    });
    makeEmbed(EmbedBlot, 'email-region-else', 'region-else', 'span', EMAIL_TOKEN_CLASS['region-else'], (n) => {
        n.textContent = 'else';
    });
    makeEmbed(EmbedBlot, 'email-region-close', 'region-close', 'span', EMAIL_TOKEN_CLASS['region-close'], (n) => {
        n.textContent = 'end';
    });

    registered = true;
}

/** Directives the variable picker can edit. Others (widget/media/…) have their own
 *  pickers and are left read-only here rather than opening the wrong one. */
const VAR_TOKENS = new Set(['var', 'config', 'customVar', 'store']);

function buildTransDirective(text: string, bindings: string): string {
    // A trans string is ONE `{{…}}` directive, so anything that could break out of it —
    // a brace pair or a newline — is stripped before escaping backslash/quote. Without
    // this, typing `{{coupon}}` into the popup would split into a broken `{{trans` + a
    // var chip + `"}}` and ship corrupt source.
    const safe = text.replace(/\{\{|\}\}/g, '').replace(/\s*\r?\n\s*/g, ' ');
    const escaped = safe.replace(/([\\"])/g, '\\$1');
    return `{{trans "${escaped}"${bindings ? ' ' + bindings : ''}}}`;
}

/** UI callbacks the shell supplies so the Quill layer stays free of Alpine/pickers. */
export interface EmailQuillOptions {
    /** Edit a `{{var}}`/`{{config}}`/… chip: given its source, resolve the replacement (or null). */
    onEditVar?: (directive: string) => Promise<string | null>;
    /** Edit a `{{trans}}` box: given its text + bindings, resolve the new values (or null). */
    onEditTrans?: (
        current: { text: string; bindings: string },
    ) => Promise<{ text: string; bindings: string } | null>;
}

/**
 * Create a Quill editor for the email Visual tab: registers the token blots, mounts a
 * compact snow toolbar (shared with {@link createStandaloneQuill}), and swaps the model's
 * tokenize/serialize in place of raw HTML — `value`/`onChange` carry `{{directive}}` source,
 * never Quill's own HTML. `options` wire the double-click editors (variable picker, trans
 * popup) supplied by the shell.
 */
export function createEmailQuill(
    host: HTMLElement,
    value: string,
    onChange: (src: string) => void,
    options: EmailQuillOptions = {},
): NebulaQuillController {
    registerEmailTokenBlots();

    const toolbar = buildSimpleToolbar();
    host.before(toolbar);

    const editor = new Quill(host, {
        modules: { toolbar: { container: toolbar } },
        theme: 'snow',
    });

    // Same guard createStandaloneQuill uses: swallow Quill 2.x selection.update throws when
    // the editor is hidden (a tab) or its contents are swapped (setHtml / dangerouslyPasteHTML).
    guardQuillSelection(editor);

    // Through the seam, not around it: this runs on mount AND on every Visual-tab re-entry
    // (`pages/email-editor.ts`), which is the #221 sequence. `swapEditorHtml` handles the empty
    // case, so there is no blank-content branch here.
    const paste = (src: string): void => {
        swapEditorHtml(editor, tokenizeEmailBody(src ?? ''));
    };

    paste(value);

    // Double-click a token to edit it: variable chips open the picker, trans boxes open the
    // popup. Both replace the atomic embed in place (delete + re-tokenize the new directive),
    // which pastes as 'user' so `onChange` fires and the source updates.
    editor.root.addEventListener('dblclick', (event) => {
        const target = event.target;
        let el = target instanceof HTMLElement ? target.closest<HTMLElement>('[data-token]') : null;
        if (!el) {
            return;
        }
        // Double-clicking the %placeholder pill edits its enclosing trans box.
        if (el.dataset.token === 'ph') {
            el = el.closest<HTMLElement>('[data-token="trans"]') ?? el;
        }
        const token = el.dataset.token ?? '';
        const blot = Quill.find(el, true) as { length?: () => number } | null;
        if (!blot) {
            return;
        }
        const index = editor.getIndex(blot as never);
        const replaceWith = (directive: string): void => {
            editor.deleteText(index, 1, 'user');
            editor.clipboard.dangerouslyPasteHTML(index, tokenizeEmailBody(directive), 'user');
        };

        if (VAR_TOKENS.has(token) && options.onEditVar) {
            event.preventDefault();
            event.stopPropagation();
            void options.onEditVar(el.dataset.src ?? '').then((directive) => {
                if (directive) {
                    replaceWith(directive);
                }
            });
        } else if (token === 'trans' && options.onEditTrans) {
            event.preventDefault();
            event.stopPropagation();
            void options
                .onEditTrans({ text: el.dataset.text ?? '', bindings: el.dataset.bindings ?? '' })
                .then((result) => {
                    if (result) {
                        replaceWith(buildTransDirective(result.text, result.bindings));
                    }
                });
        }
    });

    // No suppress flag. `swapEditorHtml` applies as `'silent'`, which emits no `text-change` at
    // all, so a swap cannot reach this handler and a guard around it could never fire. The
    // handler's own `source === 'user'` test is what keeps programmatic edits out.
    editor.on('text-change', (_delta, _oldDelta, source) => {
        if (source === 'user') {
            onChange(serializeEmailBody(editor.root));
        }
    });

    return {
        getHtml: (): string => serializeEmailBody(editor.root),
        setHtml: (src: string): void => {
            paste(src);
        },
        destroy: (): void => {
            toolbar.remove();
        },
    };
}
