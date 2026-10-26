import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest';
import { EmailEditorCore } from '../email/EmailEditorCore';
import type { EmailEditorDeps } from '../email/EmailEditorCore';
import { TextareaCodeEditor } from '../email/TextareaCodeEditor';
import type { PreviewRequest, PreviewResponse } from '../email/types';

const DEBOUNCE = 400;

interface PendingCall {
    request: PreviewRequest;
    signal: AbortSignal;
    resolve: (response: PreviewResponse) => void;
    reject: (error: unknown) => void;
}

/** A transport that records every call and lets the test resolve them by hand. */
function makeTransport() {
    const calls: PendingCall[] = [];
    const transport = (request: PreviewRequest, signal: AbortSignal): Promise<PreviewResponse> =>
        new Promise<PreviewResponse>((resolve, reject) => {
            calls.push({ request, signal, resolve, reject });
        });
    return { transport, calls };
}

function makeCore(overrides: Partial<EmailEditorDeps> = {}) {
    const sourceEl = document.createElement('textarea');
    const stylesEl = document.createElement('textarea');
    const preview = document.createElement('iframe');
    document.body.append(sourceEl, stylesEl, preview);

    const { transport, calls } = makeTransport();
    const onDirtyChange = vi.fn();
    const onError = vi.fn();
    const onWarnings = vi.fn();

    const core = new EmailEditorCore({
        source: new TextareaCodeEditor(sourceEl),
        styles: new TextareaCodeEditor(stylesEl),
        preview,
        transport,
        context: { mode: 'template', templateId: 42, type: 'html', formKey: 'FK123' },
        initial: { storeId: 3 },
        onDirtyChange,
        onError,
        onWarnings,
        debounceMs: DEBOUNCE,
        ...overrides,
    });

    return { core, sourceEl, stylesEl, preview, calls, onDirtyChange, onError, onWarnings };
}

beforeEach(() => {
    vi.useFakeTimers();
    document.body.innerHTML = '';
});

afterEach(() => {
    vi.useRealTimers();
});

describe('EmailEditorCore preview loop', () => {
    it('debounces rapid content changes into a single request', async () => {
        const { sourceEl, calls } = makeCore();

        sourceEl.value = '<p>one</p>';
        sourceEl.dispatchEvent(new Event('input'));
        sourceEl.value = '<p>two</p>';
        sourceEl.dispatchEvent(new Event('input'));
        sourceEl.value = '<p>three</p>';
        sourceEl.dispatchEvent(new Event('input'));

        expect(calls).toHaveLength(0); // still within the debounce window
        await vi.advanceTimersByTimeAsync(DEBOUNCE);

        expect(calls).toHaveLength(1);
        expect(calls[0]?.request.text).toBe('<p>three</p>');
    });

    it('sends the full request payload including form_key and preview context', async () => {
        const { core, sourceEl, stylesEl, calls } = makeCore();

        sourceEl.value = '<h1>Hi</h1>';
        stylesEl.value = 'h1 { color: red; }';
        core.setStore(7);
        core.setCssMode('custom');
        core.setCustomCss('body{margin:0}');
        core.setVarsMode('record');
        core.setRecord('1001');
        sourceEl.dispatchEvent(new Event('input'));

        await vi.advanceTimersByTimeAsync(DEBOUNCE);

        const req = calls.at(-1)?.request;
        expect(req).toMatchObject({
            mode: 'template',
            templateId: 42,
            type: 'html',
            text: '<h1>Hi</h1>',
            styles: 'h1 { color: red; }',
            storeId: 7,
            cssMode: 'custom',
            customCss: 'body{margin:0}',
            varsMode: 'record',
            recordId: '1001',
            form_key: 'FK123',
        });
    });

    it('writes the rendered html into the preview iframe and reports warnings', async () => {
        const { core, preview, calls, onWarnings } = makeCore();

        void core.refresh();
        expect(calls).toHaveLength(1);
        calls[0]?.resolve({ html: '<b>rendered</b>', warnings: ['email CSS could not be resolved'] });
        await vi.runAllTimersAsync();

        expect(preview.srcdoc).toBe('<b>rendered</b>');
        expect(onWarnings).toHaveBeenCalledWith(['email CSS could not be resolved']);
    });

    it('aborts an in-flight request and ignores its late result when superseded', async () => {
        const { sourceEl, preview, calls } = makeCore();

        sourceEl.value = 'first';
        sourceEl.dispatchEvent(new Event('input'));
        await vi.advanceTimersByTimeAsync(DEBOUNCE);
        expect(calls).toHaveLength(1);
        const first = calls[0];

        // A new edit supersedes the pending request.
        sourceEl.value = 'second';
        sourceEl.dispatchEvent(new Event('input'));
        await vi.advanceTimersByTimeAsync(DEBOUNCE);
        expect(calls).toHaveLength(2);
        expect(first?.signal.aborted).toBe(true);

        // The stale first response must not land in the iframe.
        first?.resolve({ html: 'STALE' });
        calls[1]?.resolve({ html: 'FRESH' });
        await vi.runAllTimersAsync();

        expect(preview.srcdoc).toBe('FRESH');
    });
});

describe('EmailEditorCore dirty tracking', () => {
    it('marks dirty on content change and clean on markSaved', async () => {
        const { core, sourceEl, onDirtyChange } = makeCore();

        expect(core.isDirty()).toBe(false);
        sourceEl.value = 'changed';
        sourceEl.dispatchEvent(new Event('input'));

        expect(core.isDirty()).toBe(true);
        expect(onDirtyChange).toHaveBeenLastCalledWith(true);

        core.markSaved();
        expect(core.isDirty()).toBe(false);
        expect(onDirtyChange).toHaveBeenLastCalledWith(false);
    });

    it('does not dirty the document for preview-only context changes', () => {
        const { core } = makeCore();

        core.setStore(9);
        core.setForceTheme(5);
        core.setVarsMode('record');
        core.setRecord('1');

        expect(core.isDirty()).toBe(false);
    });

    it('treats a custom-CSS override as a content change', () => {
        const { core } = makeCore();
        core.setCustomCss('a{}');
        expect(core.isDirty()).toBe(true);
    });
});

describe('EmailEditorCore insert + teardown', () => {
    it('inserts a directive at the caret and re-renders', async () => {
        const { core, sourceEl, calls } = makeCore();
        sourceEl.value = 'AB';
        sourceEl.selectionStart = 1;
        sourceEl.selectionEnd = 1;

        core.insertIntoSource('{{var x}}');

        expect(sourceEl.value).toBe('A{{var x}}B');
        expect(core.isDirty()).toBe(true);

        await vi.advanceTimersByTimeAsync(DEBOUNCE);
        expect(calls.at(-1)?.request.text).toBe('A{{var x}}B');
    });

    it('stops rendering after destroy()', async () => {
        const { core, sourceEl, calls } = makeCore();
        core.destroy();

        sourceEl.value = 'x';
        sourceEl.dispatchEvent(new Event('input'));
        await vi.advanceTimersByTimeAsync(DEBOUNCE * 2);

        expect(calls).toHaveLength(0);
    });
});
