import { describe, expect, it, vi } from 'vitest';
import { createPromptStore, installPrompt } from '../prompt';

/**
 * The contract that matters is the one `window.prompt` had, plus the one thing it
 * could not do: refuse a value and stay open.
 */
describe('createPromptStore', () => {
    it('resolves the trimmed value', async () => {
        const s = createPromptStore();
        const p = s.show({ title: 'Name it' });

        s.value = '  Gift options  ';
        s.submit();

        await expect(p).resolves.toBe('Gift options');
    });

    /**
     * `null` and `''` are different answers — "backed out" versus "cleared the field".
     * `window.prompt` drew the same line and the attribute-set editor relies on it.
     */
    it('resolves null on cancel, not an empty string', async () => {
        const s = createPromptStore();
        const p = s.show({ title: 'Name it', value: 'Existing' });

        s.cancel();

        await expect(p).resolves.toBeNull();
    });

    it('resolves an empty string when the field is cleared and submitted', async () => {
        const s = createPromptStore();
        const p = s.show({ title: 'Name it', value: 'Existing' });

        s.value = '';
        s.submit();

        await expect(p).resolves.toBe('');
    });

    it('starts from the value it was given, so a rename begins with the current name', () => {
        const s = createPromptStore();
        void s.show({ title: 'Rename', value: 'General' });

        expect(s.value).toBe('General');
        expect(s.open).toBe(true);
    });

    /**
     * The whole reason this is a primitive rather than prompt-plus-alert: a refusal
     * keeps the dialog open with the value still in it.
     */
    it('stays open and reports why when validation refuses', async () => {
        const s = createPromptStore();
        const p = s.show({
            title: 'Add group',
            validate: (v) => (v === 'General' ? 'A group with this name already exists.' : null),
        });

        s.value = 'General';
        s.submit();

        expect(s.open).toBe(true);
        expect(s.error).toBe('A group with this name already exists.');

        // and the caller is still waiting, not resolved with a bad value
        let settled = false;
        void p.then(() => { settled = true; });
        await Promise.resolve();
        expect(settled).toBe(false);

        s.value = 'Shipping';
        s.submit();
        await expect(p).resolves.toBe('Shipping');
        expect(s.open).toBe(false);
    });

    it('validates the trimmed value, not the raw one', () => {
        const seen: string[] = [];
        const s = createPromptStore();
        void s.show({ title: 'Add group', validate: (v) => { seen.push(v); return null; } });

        s.value = '   padded   ';
        s.submit();

        expect(seen).toEqual(['padded']);
    });

    it('clears the previous error when reopened', async () => {
        const s = createPromptStore();
        void s.show({ title: 'x', validate: () => 'no' });
        s.submit();
        expect(s.error).toBe('no');
        s.cancel();

        void s.show({ title: 'x' });
        expect(s.error).toBe('');
    });

    /** Matches confirm's behaviour: a second call while open is refused, not queued. */
    it('refuses a concurrent call rather than queueing it', async () => {
        const s = createPromptStore();
        const first = s.show({ title: 'first' });
        const second = s.show({ title: 'second' });

        await expect(second).resolves.toBeNull();
        expect(s.options?.title).toBe('first');

        s.cancel();
        await expect(first).resolves.toBeNull();
    });

    it('defaults the field label to the title', () => {
        const s = createPromptStore();
        void s.show({ title: 'Name this passkey' });

        expect(s.options?.label).toBe('Name this passkey');
    });

    /**
     * A secret must be askable (#134): the template binds the field's type to
     * this option, so 'password' masks the value; the default stays 'text' so
     * every existing call site renders exactly as before.
     */
    it('resolves inputType to text unless a caller asks for password', () => {
        const s = createPromptStore();
        void s.show({ title: 'Name it' });
        expect(s.options?.inputType).toBe('text');

        s.cancel();
        void s.show({ title: 'Enter the token', inputType: 'password' });
        expect(s.options?.inputType).toBe('password');
        s.cancel();
    });

    it('does not throw when nothing is listening', () => {
        const s = createPromptStore();
        expect(() => s.cancel()).not.toThrow();
        expect(() => s.submit()).not.toThrow();
    });

    it('runs no validator after a cancel', () => {
        const validate = vi.fn(() => null);
        const s = createPromptStore();
        void s.show({ title: 'x', validate });

        s.cancel();
        s.submit();

        expect(validate).not.toHaveBeenCalled();
    });
});

/**
 * The second-Escape case: the dialog closes with no cancelable `cancel` event, so the
 * template's handler never runs. The `close` listener installed by installPrompt() settles
 * the promise with null and frees the store for the next prompt().
 */
describe('installPrompt — a native close reconciles the store', () => {
    it('resolves null on a close that bypassed cancel, and the next prompt() opens', async () => {
        document.body.innerHTML = '<dialog id="nebula-prompt-dialog"></dialog>';
        const dlg = document.getElementById('nebula-prompt-dialog') as HTMLDialogElement;
        const store = installPrompt();

        const first = store.show({ title: 'Name it' });
        expect(dlg.open).toBe(true);

        dlg.close();

        await expect(first).resolves.toBeNull();
        expect(store.open).toBe(false);

        store.show({ title: 'Again' });
        expect(store.open).toBe(true);
        expect(dlg.open).toBe(true);
    });
});
