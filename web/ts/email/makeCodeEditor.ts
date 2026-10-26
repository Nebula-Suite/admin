import { CodeMirrorEditor } from './CodeMirrorEditor';
import type { CodeLanguage } from './CodeMirrorEditor';
import { TextareaCodeEditor } from './TextareaCodeEditor';
import type { CodeEditor } from './types';

/**
 * Build the richest code editor available for a `<textarea>` hook: CodeMirror
 * (syntax highlighting + line numbers + {{directive}} colouring) mounted into the
 * textarea's container, with the plain textarea kept as a silent fallback if
 * CodeMirror ever throws. Shared by the template editor and the header/footer
 * design page.
 */
export function makeCodeEditor(textarea: HTMLTextAreaElement, language: CodeLanguage): CodeEditor {
    const container = textarea.parentElement;
    if (container) {
        try {
            textarea.style.display = 'none';
            return new CodeMirrorEditor(container, textarea.value, language);
        } catch {
            textarea.style.display = '';
        }
    }
    return new TextareaCodeEditor(textarea);
}
