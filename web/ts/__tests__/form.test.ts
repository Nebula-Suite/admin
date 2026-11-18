import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createForm, handleNebulaFormSubmit, registerForm, serializeModels } from '../form';

describe('createForm', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        // No validator / model store registered → prepareSubmit passes straight through.
        (window as unknown as { Nebula?: unknown }).Nebula = undefined;
        (window as unknown as { Alpine: { store: () => undefined } }).Alpine = {
            store: () => undefined,
        };
    });

    it('saveWithNext adds a next_item hidden input and submits', () => {
        const form = document.createElement('form');
        document.body.appendChild(form);
        const submitSpy = vi
            .spyOn(HTMLFormElement.prototype, 'requestSubmit')
            .mockImplementation(() => undefined);

        const f = createForm();
        f.saveWithNext(form, '42');

        const input = form.querySelector<HTMLInputElement>('input[name="next_item"]');
        expect(input).not.toBeNull();
        expect(input?.value).toBe('42');
        expect(submitSpy).toHaveBeenCalledOnce();
        expect(f.saving).toBe(true);
        submitSpy.mockRestore();
    });

    it('saveWithNext replaces an existing next_item value', () => {
        const form = document.createElement('form');
        const existing = document.createElement('input');
        existing.type = 'hidden';
        existing.name = 'next_item';
        existing.value = 'old';
        form.appendChild(existing);
        document.body.appendChild(form);
        const submitSpy = vi
            .spyOn(HTMLFormElement.prototype, 'requestSubmit')
            .mockImplementation(() => undefined);

        createForm().saveWithNext(form, '99');

        const inputs = form.querySelectorAll<HTMLInputElement>('input[name="next_item"]');
        expect(inputs).toHaveLength(1);
        expect(inputs[0]?.value).toBe('99');
        submitSpy.mockRestore();
    });

    /**
     * The second fail-open seam, and the bigger one: this path is every Nebula-owned form in the
     * admin, not the three sales documents `legacy-form-validate.ts` covers. It must keep
     * submitting when the validator is absent — and it must say that it did, or a bundle that
     * never loaded is indistinguishable from one that did.
     */
    it('says it failed open when the validator is absent, and still submits', () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        const form = document.createElement('form');
        form.id = 'nebula_form';
        document.body.appendChild(form);
        (window as unknown as { Nebula: { developerMode: boolean } }).Nebula = {
            developerMode: true,
        };
        const submitSpy = vi
            .spyOn(HTMLFormElement.prototype, 'requestSubmit')
            .mockImplementation(() => undefined);

        createForm().saveWithNext(form, '42');

        expect(submitSpy).toHaveBeenCalledOnce();
        expect(warn).toHaveBeenCalledTimes(1);
        expect(String(warn.mock.calls[0]?.[0])).toContain('[fail-open]');
        expect(String(warn.mock.calls[0]?.[0])).toContain('nebulaForm');
        submitSpy.mockRestore();
        warn.mockRestore();
    });

    it('says nothing about failing open outside developer mode', () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        const form = document.createElement('form');
        document.body.appendChild(form);
        const submitSpy = vi
            .spyOn(HTMLFormElement.prototype, 'requestSubmit')
            .mockImplementation(() => undefined);

        createForm().saveWithNext(form, '42');

        expect(submitSpy).toHaveBeenCalledOnce();
        expect(warn).not.toHaveBeenCalled();
        submitSpy.mockRestore();
        warn.mockRestore();
    });

    it('saveWithNext does not submit when the DOM validator fails', () => {
        const form = document.createElement('form');
        document.body.appendChild(form);
        (window as unknown as { Nebula: { validateForm: () => boolean } }).Nebula = {
            validateForm: () => false,
        };
        const submitSpy = vi
            .spyOn(HTMLFormElement.prototype, 'requestSubmit')
            .mockImplementation(() => undefined);

        const f = createForm();
        f.saveWithNext(form, '42');

        expect(submitSpy).not.toHaveBeenCalled();
        expect(form.querySelector('input[name="next_item"]')).toBeNull();
        submitSpy.mockRestore();
    });
});

describe('handleNebulaFormSubmit (serialize on every submit)', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    function withModelStore(serializeAll: (form: HTMLFormElement) => void): void {
        (window as unknown as { Alpine: { store: (n: string) => unknown } }).Alpine = {
            store: (name: string) => (name === 'nebulaModels' ? { serializeAll } : undefined),
        };
    }

    it('serializes models when a Nebula form is submitted (Enter key / requestSubmit path)', () => {
        const serializeAll = vi.fn();
        withModelStore(serializeAll);
        const form = document.createElement('form');
        form.setAttribute('x-ref', 'nebulaForm');
        document.body.appendChild(form);

        handleNebulaFormSubmit({ target: form } as unknown as Event);

        expect(serializeAll).toHaveBeenCalledWith(form);
    });

    it('also serializes the EAV form shell', () => {
        const serializeAll = vi.fn();
        withModelStore(serializeAll);
        const form = document.createElement('form');
        form.setAttribute('x-ref', 'nebulaEavForm');
        document.body.appendChild(form);

        handleNebulaFormSubmit({ target: form } as unknown as Event);

        expect(serializeAll).toHaveBeenCalledWith(form);
    });

    it('ignores submit events from forms that are not Nebula forms', () => {
        const serializeAll = vi.fn();
        withModelStore(serializeAll);
        const form = document.createElement('form'); // no x-ref marker
        document.body.appendChild(form);

        handleNebulaFormSubmit({ target: form } as unknown as Event);

        expect(serializeAll).not.toHaveBeenCalled();
    });

    it('serializeModels is a no-op when no model store is registered', () => {
        (window as unknown as { Alpine?: unknown }).Alpine = undefined;
        const form = document.createElement('form');

        expect(() => serializeModels(form)).not.toThrow();
    });
});

// Regression guard for P0-2 (silent data loss): Nebula fields carry NO `name`
// attribute — their values only reach the POST body via serializeAll() run from
// the form's `submit` event. This exercises the REAL, registered capture-phase
// document listener (not the exported handler in isolation) by dispatching a
// genuine `submit` event — the exact thing an Enter keypress or requestSubmit()
// fires — and proves the business field is already in the form before the native
// submit proceeds. If the wiring in registerForm() ever regresses, this breaks.
describe('registerForm — serialize on a real submit event (Enter / requestSubmit)', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('writes a model-backed business field into the form before submit proceeds', () => {
        // A model whose serializeAll() injects the hidden field that has no name of
        // its own — the field that is silently dropped if serialization is skipped.
        const serializeAll = vi.fn((form: HTMLFormElement) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'title';
            input.value = 'Hello Nebula';
            form.appendChild(input);
        });
        (window as unknown as { Alpine: { store: (n: string) => unknown } }).Alpine = {
            store: (name: string) => (name === 'nebulaModels' ? { serializeAll } : undefined),
        };

        // Install the real document-level capture-phase `submit` listener.
        registerForm();

        const form = document.createElement('form');
        form.setAttribute('x-ref', 'nebulaForm');
        document.body.appendChild(form);

        // Stand-in for the native submit: capture what the form looks like once the
        // event reaches the target/bubble phase. Serialization happens in the earlier
        // capture phase, so the business field must already be present here.
        let titleWhenSubmitFires: string | null = null;
        form.addEventListener('submit', (e) => {
            e.preventDefault(); // don't let jsdom attempt a navigation
            titleWhenSubmitFires =
                form.querySelector<HTMLInputElement>('input[name="title"]')?.value ?? null;
        });

        // Fire a genuine submit event (Enter key / HTMLFormElement.requestSubmit()).
        form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));

        expect(serializeAll).toHaveBeenCalledWith(form);
        expect(titleWhenSubmitFires).toBe('Hello Nebula');
    });

    it('does not serialize a plain (non-Nebula) form on submit', () => {
        const serializeAll = vi.fn();
        (window as unknown as { Alpine: { store: (n: string) => unknown } }).Alpine = {
            store: (name: string) => (name === 'nebulaModels' ? { serializeAll } : undefined),
        };

        registerForm();

        const form = document.createElement('form'); // no x-ref marker
        document.body.appendChild(form);
        form.addEventListener('submit', (e) => e.preventDefault());

        form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));

        expect(serializeAll).not.toHaveBeenCalled();
    });
});

describe('submitTo confirm options', () => {
    let originalNebula: typeof window.Nebula;

    beforeEach(() => {
        originalNebula = window.Nebula;
    });

    afterEach(() => {
        if (originalNebula) {
            window.Nebula = originalNebula;
        } else {
            delete window.Nebula;
        }
    });

    function setup(ok = true) {
        const confirm = vi.fn().mockResolvedValue(ok);
        (window as unknown as { Nebula: unknown }).Nebula = { confirm };
        const form = document.createElement('form');
        form.requestSubmit = vi.fn();
        return { state: createForm(), form, confirm };
    }

    it('passes danger and a custom label to the dialog', async () => {
        const { state, form, confirm } = setup();

        await state.submitTo(form, '/approve', 'Body', 'Approve this request?', false, 'Approve');

        expect(confirm).toHaveBeenCalledWith({
            title: 'Approve this request?',
            message: 'Body',
            danger: false,
            confirmText: 'Approve',
        });
        expect(form.requestSubmit).toHaveBeenCalledOnce();
    });

    it('stays destructive without a label when danger is left at its default', async () => {
        const { state, form, confirm } = setup();

        await state.submitTo(form, '/delete', 'Body', 'Delete?');

        expect(confirm).toHaveBeenCalledWith({ title: 'Delete?', message: 'Body', danger: true });
    });

    it('does not submit when the dialog is cancelled', async () => {
        const { state, form } = setup(false);

        await state.submitTo(form, '/approve', 'Body', 'Title', false, 'Approve');

        expect(form.requestSubmit).not.toHaveBeenCalled();
    });
});

describe('submitToModal', () => {
    function setup(withDialog = true) {
        document.body.innerHTML = '';
        const form = document.createElement('form');
        form.setAttribute('action', '/original/save');
        form.submit = vi.fn();
        document.body.appendChild(form);

        let dialog: HTMLDialogElement | null = null;
        if (withDialog) {
            dialog = document.createElement('dialog');
            dialog.id = 'nebula-form-preview';
            dialog.showModal = vi.fn();
            const frame = document.createElement('iframe');
            frame.id = 'nebula-form-preview-frame';
            frame.setAttribute('name', 'nebula-form-preview-frame');
            dialog.appendChild(frame);
            const h = document.createElement('h2');
            h.id = 'nebula-form-preview-title';
            dialog.appendChild(h);
            document.body.appendChild(dialog);
        }

        (window as unknown as { Alpine: unknown }).Alpine = { store: () => ({ serializeAll: () => {} }) };

        return { state: createForm(), form, dialog };
    }

    it('posts the form into the preview iframe and opens the dialog', () => {
        const { state, form, dialog } = setup();

        state.submitToModal(form, '/newsletter/template/preview', 'Preview Template');

        expect(form.submit).toHaveBeenCalledOnce();
        expect(dialog?.showModal).toHaveBeenCalledOnce();
        expect(document.getElementById('nebula-form-preview-title')?.textContent).toBe('Preview Template');
    });

    /**
     * The form is the real edit form. If its action or target were left pointing
     * at the preview, the next Save would post the record to the preview route
     * and land in the iframe instead of saving.
     */
    it('puts the form action and target back afterwards', () => {
        const { state, form } = setup();

        state.submitToModal(form, '/newsletter/template/preview');

        expect(form.getAttribute('action')).toBe('/original/save');
        expect(form.getAttribute('target')).toBeNull();
    });

    it('does nothing when the dialog is not on the page', () => {
        const { state, form } = setup(false);

        state.submitToModal(form, '/newsletter/template/preview');

        expect(form.submit).not.toHaveBeenCalled();
        expect(form.getAttribute('action')).toBe('/original/save');
    });

    it('does nothing without a form or a url', () => {
        const { state, form } = setup();

        state.submitToModal(null, '/x');
        state.submitToModal(form, '');

        expect(form.submit).not.toHaveBeenCalled();
    });
});

/**
 * The shell now carries `novalidate`, so Nebula's validator is the only gate. For a custom shell
 * that does not, the browser refusing requestSubmit() fires no submit event — the "Saving…"
 * overlay would stay up forever. `invalid` is the only signal, and it does not bubble.
 */
describe('registerForm — the save overlay comes down when the browser refuses the submit', () => {
    it('hides the overlay on an invalid event from inside a Nebula form', () => {
        document.body.innerHTML = '<form data-nebula-form="x" x-ref="nebulaForm"><input name="a" required></form>';
        registerForm();
        window.Nebula?.showSaveLoader?.();
        expect(document.getElementById('nebula-save-overlay')).not.toBeNull();

        const input = document.querySelector('input') as HTMLInputElement;
        input.dispatchEvent(new Event('invalid', { bubbles: false, cancelable: true }));

        expect(document.getElementById('nebula-save-overlay')).toBeNull();
    });
});
