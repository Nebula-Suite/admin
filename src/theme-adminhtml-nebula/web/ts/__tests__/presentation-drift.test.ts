/**
 * Keeps presentation out of TypeScript.
 *
 * D29: the axis-B inventory greps `.phtml`, so anything a component renders from
 * code is invisible to it. `ts/rule-editor.ts` held 45 raw coloured utilities
 * nobody had ever counted; `ts/toast.ts` and `ts/form.ts` were worse, because
 * they used inline `style="…"`, which beats every author rule — tailwind-bridge
 * cannot remap what it cannot select, so those were not merely uncounted but
 * unfixable from CSS. The save overlay painted a white sheet over a dark admin
 * on every save, and no stylesheet anywhere could have stopped it.
 *
 * A counter would go stale. This is the guard instead, and it checks the two
 * things that made those bugs invisible rather than trying to police style in
 * general:
 *
 *   1. no raw coloured Tailwind utility in a class string, and
 *   2. no hard-coded colour in an inline style or a `.style.*` assignment.
 *
 * Dynamic geometry stays legal — `timerBar.style.width`, the drag ghost's
 * opacity, a scroll lock, show/hide on a grid column. Those are behaviour, and
 * behaviour belongs in the component. Colour is not behaviour.
 */

import { describe, expect, it } from 'vitest';

// Node's types come from ./node-shim.d.ts — see the note there for why they are
// hand-declared rather than pulled in as @types/node.
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { dirname, join } from 'node:path';

// import.meta.url rather than __dirname: the bundles are ES modules and the
// CommonJS globals are not declared under this tsconfig either.
const TS_ROOT = join(dirname(new URL(import.meta.url).pathname), '..');

/**
 * `pages/dashboard.ts` is Nebula Pro's dashboard: excluded from build.mjs and
 * from tsconfig, loaded by no template, and dead until the Command Center work
 * wires it. Whoever does that owns its ~170 lines of generated markup and 6 raw
 * utilities, and should delete this exclusion in the same change.
 */
// `pages/dashboard.ts` was the one carve-out here. It left for
// qoliber/module-nebula-dashboard on 2026-08-04 (OPEN-WAVES.md D37), so this guard now covers
// every TypeScript file in the package with no exceptions beyond the tests themselves.
const EXCLUDED = ['__tests__'];

const HUES = [
    'gray', 'slate', 'zinc', 'neutral', 'stone', 'red', 'orange', 'amber',
    'yellow', 'lime', 'green', 'emerald', 'teal', 'cyan', 'sky', 'blue',
    'indigo', 'violet', 'purple', 'fuchsia', 'pink', 'rose',
].join('|');

const PREFIXES = 'bg|text|border|ring|from|to|via|divide|placeholder|decoration|outline|accent|caret|fill|stroke';

/** e.g. `text-indigo-500`, `bg-gray-50`. */
const RAW_UTILITY = new RegExp(`\\b(?:${PREFIXES})-(?:${HUES})-[0-9]+`, 'g');

/** A colour literal: #abc, #aabbcc, rgb(...), rgba(...), hsl(...). */
const COLOUR_LITERAL = /#[0-9a-fA-F]{3,8}\b|\br?g?b?a?\(\s*\d+\s*,|\brgba?\(|\bhsla?\(/;

/** `style="…"` inside a built markup string, and `el.style.foo = '…'`. */
const INLINE_STYLE = /style\s*=\s*"([^"]*)"/g;
const STYLE_ASSIGN = /\.style\.[a-zA-Z]+\s*=\s*(['"])([^'"]*)\1/g;
const CSS_TEXT = /\.style\.cssText\s*=/g;

function tsFiles(dir: string, acc: string[] = []): string[] {
    for (const entry of readdirSync(dir)) {
        const full = join(dir, entry);
        if (statSync(full).isDirectory()) {
            tsFiles(full, acc);
        } else if (entry.endsWith('.ts')) {
            acc.push(full);
        }
    }
    return acc;
}

function inScope(): { path: string; rel: string; src: string }[] {
    return tsFiles(TS_ROOT)
        .map((path) => ({ path, rel: path.slice(TS_ROOT.length + 1).replace(/\\/g, '/') }))
        .filter(({ rel }) => !EXCLUDED.some((ex) => rel === ex || rel.startsWith(ex + '/')))
        .map((f) => ({ ...f, src: readFileSync(f.path, 'utf8') }));
}

describe('presentation does not live in TypeScript', () => {
    it('finds the sources at all', () => {
        // Guards the guard: a wrong TS_ROOT would make every assertion below
        // pass over an empty list, which is exactly how a drift test dies quietly.
        const files = inScope();
        expect(files.length).toBeGreaterThan(20);
        expect(files.some((f) => f.rel === 'toast.ts')).toBe(true);
    });

    it('has no raw coloured Tailwind utility in any class string', () => {
        const offenders: string[] = [];

        for (const { rel, src } of inScope()) {
            src.split('\n').forEach((line, i) => {
                const hits = line.match(RAW_UTILITY);
                if (hits) offenders.push(`${rel}:${i + 1}  ${hits.join(', ')}`);
            });
        }

        expect(offenders,
            'Raw coloured utilities in TypeScript are invisible to the axis-B inventory, '
            + 'which greps .phtml. Use a component class:\n  ' + offenders.join('\n  '),
        ).toEqual([]);
    });

    it('has no hard-coded colour in an inline style or a style assignment', () => {
        const offenders: string[] = [];

        for (const { rel, src } of inScope()) {
            src.split('\n').forEach((line, i) => {
                const found = new Set<string>();

                for (const m of line.matchAll(INLINE_STYLE)) {
                    if (COLOUR_LITERAL.test(m[1] ?? '')) found.add(m[0]);
                }
                for (const m of line.matchAll(STYLE_ASSIGN)) {
                    if (COLOUR_LITERAL.test(m[2] ?? '')) found.add(m[0]);
                }
                // cssText takes a whole declaration block; treat any colour on
                // that line as presentation, since the block cannot be styled
                // from CSS at all.
                if (CSS_TEXT.test(line) && COLOUR_LITERAL.test(line)) found.add('style.cssText');

                if (found.size) offenders.push(`${rel}:${i + 1}  ${[...found].join(', ')}`);
            });
        }

        expect(offenders,
            'An inline style beats every author rule, so a colour set here cannot be '
            + 'themed, bridged or overridden — this is what made the save overlay white '
            + 'on a dark admin. Move it to a component class:\n  ' + offenders.join('\n  '),
        ).toEqual([]);
    });
});
