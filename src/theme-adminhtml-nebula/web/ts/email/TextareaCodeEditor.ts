import type { CodeEditor } from './types';

/**
 * Zero-dependency {@link CodeEditor} backed by a plain `<textarea>`.
 *
 * This is the portable fallback and the unit-test target: it needs no build
 * step and no browser features beyond `selectionStart`/`selectionEnd`, so the
 * core can be exercised in happy-dom. {@link CodeMirrorEditor} is the richer
 * implementation (syntax highlighting, line numbers) selected at runtime when
 * its bundle is present; both satisfy the same interface, so the core and the
 * native-admin port never know which one they are driving.
 */
export class TextareaCodeEditor implements CodeEditor {
    private handler: ((value: string) => void) | null = null;

    private readonly onInput = (): void => {
        this.handler?.(this.textarea.value);
    };

    constructor(private readonly textarea: HTMLTextAreaElement) {
        this.textarea.addEventListener('input', this.onInput);
    }

    getValue(): string {
        return this.textarea.value;
    }

    setValue(value: string): void {
        this.textarea.value = value;
    }

    onChange(handler: (value: string) => void): void {
        this.handler = handler;
    }

    insertAtCursor(text: string): void {
        const start = this.textarea.selectionStart ?? this.textarea.value.length;
        const end = this.textarea.selectionEnd ?? this.textarea.value.length;
        const before = this.textarea.value.slice(0, start);
        const after = this.textarea.value.slice(end);

        this.textarea.value = before + text + after;

        // Drop the caret just after the inserted text so a second insert appends
        // rather than overwriting the first.
        const caret = start + text.length;
        this.textarea.selectionStart = caret;
        this.textarea.selectionEnd = caret;

        // Mirror what a keystroke would do, so the core's change handler fires.
        this.onInput();
    }

    focus(): void {
        this.textarea.focus();
    }

    destroy(): void {
        this.textarea.removeEventListener('input', this.onInput);
        this.handler = null;
    }
}
