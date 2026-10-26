/**
 * `makeCodeEditor`, published separately from the rest of the email kit.
 *
 * Split out on 2026-08-24, the day the block builder became a separate package. Bundled with
 * the kit it was 550kb of a 573kb file, all of it CodeMirror — and the builder canvas, which
 * loads the kit on every visit, has no code editor on it at all. The Header & Footer screen
 * is the only Pro surface that wants one.
 *
 * Same contract rules as ts/email/kit.ts: the global's name is depended on by
 * qoliber/module-nebula-email-block-builder. Do not rename it without changing that package
 * in the same wave.
 */
import { makeCodeEditor } from './makeCodeEditor';

const codeEditorKit = { makeCodeEditor } as const;

declare global {
    interface Window { NebulaEmailCodeEditor?: typeof codeEditorKit }
}

window.NebulaEmailCodeEditor = codeEditorKit;

export type NebulaEmailCodeEditorKit = typeof codeEditorKit;
