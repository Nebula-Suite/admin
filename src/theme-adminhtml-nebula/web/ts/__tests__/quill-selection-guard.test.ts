/**
 * NA#221: after a Show HTML → Show Editor round trip, the visual editor silently
 * stopped committing — keystrokes rendered in the DOM, `text-change` never fired,
 * and Save posted content other than what the admin was looking at.
 *
 * The mechanism, measured on Quill 2.0.3's own source: the `SCROLL_UPDATE` handler
 * calls `selection.getRange()` BEFORE `modify()` runs `editor.update()` and emits
 * `text-change`. `getRange()` → `normalizedToRange()` → `scroll.find(node)` can
 * return null for a node the scroll cannot resolve (the toggle's content swap is
 * one way to get there), and `blot.offset(...)` then throws
 * `Cannot read properties of null (reading 'offset')` — aborting ingestion before
 * the emit. `guardQuillSelection` wrapped only `selection.update`, so the throw
 * escaped, and the editor kept rendering keystrokes while the model stopped
 * following. These tests poison `scroll.find` to produce the measured crash class
 * at the measured line, and pin that a commit still happens.
 */
import { describe, expect, it, vi } from 'vitest';
import Quill from 'quill';
import { guardQuillSelection } from '../fields/quill';

type PoisonableQuill = Quill & {
    scroll: { find: (node: Node, bubble?: boolean) => unknown };
    selection: {
        getNativeRange: () => unknown;
        getRange: () => unknown[];
    };
};

function editorWithGuard(): PoisonableQuill {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const quill = new Quill(host) as PoisonableQuill;
    guardQuillSelection(quill);
    quill.setText('hello world\n');

    return quill;
}

/**
 * Put the selection machinery into the #221 poisoned state: a native range whose
 * node the scroll cannot resolve to a blot. The poison is scoped to the
 * SELECTION'S node only — in the real broken state typing still mutates nodes
 * the scroll knows, and ingestion of those must keep working; it was only the
 * selection lookup ahead of ingestion that threw and took the commit with it.
 */
function poison(quill: PoisonableQuill): void {
    const orphan = document.createTextNode('orphan');
    const extra = document.createElement('p');
    extra.appendChild(orphan);
    quill.root.appendChild(extra);

    quill.selection.getNativeRange = () => ({
        start: { node: orphan, offset: 1 },
        end: { node: orphan, offset: 1 },
        native: { collapsed: true } as unknown as AbstractRange,
    });

    const originalFind = quill.scroll.find.bind(quill.scroll);
    quill.scroll.find = (node: Node, bubble?: boolean) =>
        (node === orphan || node === extra ? null : originalFind(node, bubble));
}

function typeIntoDom(quill: Quill): void {
    const paragraph = quill.root.querySelector('p');
    paragraph?.appendChild(document.createTextNode('X'));
    quill.update('user');
}

describe('guardQuillSelection vs the #221 dead-commit state', () => {
    it('a healthy editor commits a DOM mutation as a text-change', () => {
        const quill = editorWithGuard();
        const committed = vi.fn();
        quill.on('text-change', committed);

        typeIntoDom(quill);

        expect(committed).toHaveBeenCalled();
        expect(quill.getText()).toContain('X');
    });

    it('the poisoned editor still commits: the edit reaches the model and text-change fires', () => {
        const quill = editorWithGuard();
        const committed = vi.fn();
        quill.on('text-change', committed);

        poison(quill);
        typeIntoDom(quill);

        // Before the fix these two are the measured failure: the keystroke is in
        // the DOM, the model never hears about it, and Save posts the old content.
        expect(committed).toHaveBeenCalled();
        expect(quill.getText()).toContain('X');
    });

    it('the first recovery warns, later ones debug-log, and every one is counted', () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => undefined);
        const debug = vi.spyOn(console, 'debug').mockImplementation(() => undefined);
        const quill = editorWithGuard() as PoisonableQuill & {
            __nebulaGuardStats?: Record<string, number>;
        };

        poison(quill);
        typeIntoDom(quill);
        typeIntoDom(quill);

        const guardWarnings = warn.mock.calls.filter(
            (call) => String(call[0]).includes('selection')
        );
        expect(guardWarnings.length).toBe(1);

        // #221's window lesson: absence of a second WARN must never be
        // unreadable. Every catch counts on the instance, and later catches
        // leave a debug breadcrumb, so "recovering quietly" and "dying
        // elsewhere" are distinguishable from a browser console.
        expect(quill.__nebulaGuardStats?.getRange ?? 0).toBeGreaterThan(1);
        expect(debug.mock.calls.length).toBeGreaterThan(0);

        warn.mockRestore();
        debug.mockRestore();
    });

    it('getRange reports no selection rather than a half-mapped one while poisoned', () => {
        const quill = editorWithGuard();
        poison(quill);

        expect(quill.selection.getRange()).toEqual([null, null]);
    });
});
