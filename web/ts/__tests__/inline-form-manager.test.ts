import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createInlineFormManager } from '../components/inline-form-manager';

/**
 * The variable manager reuses one server-rendered form for create and edit, so the
 * interesting behaviour is all in what "reset" means in each mode and in the fact that
 * saving is a real form.submit() rather than a fetch.
 */

/** A stand-in for the rendered variable form. */
function renderForm(values: Record<string, string> = {}): HTMLFormElement {
    const form = document.createElement('form');
    form.id = 'edit_form';
    form.innerHTML = `
        <input name="variable[variable_id]" value="${values.variable_id ?? ''}">
        <input name="variable[code]" value="${values.code ?? ''}">
        <input name="variable[name]" value="${values.name ?? ''}">
    `;
    // A rendered form arrives with its values as the defaults.
    form.querySelectorAll('input').forEach((i) => {
        i.defaultValue = i.value;
    });
    form.submit = vi.fn();
    document.body.appendChild(form);
    return form;
}

const BLANK = ['variable[variable_id]', 'variable[code]', 'variable[name]'];

function mount<T>(state: T): T {
    (state as unknown as { $nextTick: (fn: () => void) => void }).$nextTick = (fn) => fn();
    return state;
}

const valueOf = (form: HTMLFormElement, name: string): string =>
    form.querySelector<HTMLInputElement>(`[name="${name}"]`)?.value ?? '';

describe('createInlineFormManager', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        (window as unknown as { Nebula?: unknown }).Nebula = {};
    });

    it('starts closed', () => {
        expect(createInlineFormManager({}).modalOpen).toBe(false);
    });

    describe('openForCreate', () => {
        it('blanks the edit form so a new record does not inherit the old one', () => {
            const form = renderForm({ variable_id: '7', code: 'old_code', name: 'Old' });
            const m = mount(createInlineFormManager({ createBlankFields: BLANK }));

            m.openForCreate();

            expect(m.modalOpen).toBe(true);
            expect(valueOf(form, 'variable[code]')).toBe('');
            expect(valueOf(form, 'variable[variable_id]')).toBe('');
        });

        it('clears the defaults too, so a later reset stays empty', () => {
            const form = renderForm({ code: 'old_code' });
            const m = mount(createInlineFormManager({ createBlankFields: BLANK }));

            m.openForCreate();
            form.querySelector<HTMLInputElement>('[name="variable[code]"]')!.value = 'typed';
            m.resetForm();

            expect(valueOf(form, 'variable[code]')).toBe('');
        });

        it('drops edit mode, so Back returns to the listing rather than navigating', () => {
            renderForm();
            const m = mount(createInlineFormManager({ isEditing: true }));
            m.openForCreate();
            expect(m.isEditing).toBe(false);
        });
    });

    describe('resetForm', () => {
        it('restores the stored values when editing', () => {
            const form = renderForm({ code: 'stored' });
            const m = mount(createInlineFormManager({ isEditing: true, createBlankFields: BLANK }));

            form.querySelector<HTMLInputElement>('[name="variable[code]"]')!.value = 'typed';
            m.resetForm();

            expect(valueOf(form, 'variable[code]')).toBe('stored');
        });

        it('clears leftover validation markers', () => {
            const form = renderForm();
            const bad = form.querySelector('input')!;
            bad.classList.add('mage-error');
            const message = document.createElement('div');
            message.className = 'admin__field-error';
            form.appendChild(message);
            const m = mount(createInlineFormManager({ isEditing: true }));

            m.resetForm();

            expect(bad.classList.contains('mage-error')).toBe(false);
            expect(form.querySelector('.admin__field-error')).toBeNull();
        });

        it('tells Alpine-driven fields their value changed', () => {
            const form = renderForm({ code: 'stored' });
            const seen: string[] = [];
            form.addEventListener('input', () => seen.push('input'));
            form.addEventListener('change', () => seen.push('change'));
            const m = mount(createInlineFormManager({ isEditing: true }));

            m.resetForm();

            expect(seen).toContain('input');
            expect(seen).toContain('change');
        });
    });

    describe('submitForm', () => {
        it('posts the form with an empty back flag', () => {
            const form = renderForm();
            const m = mount(createInlineFormManager({}));

            m.submitForm();

            expect(form.submit).toHaveBeenCalledOnce();
            expect(valueOf(form, 'back')).toBe('');
        });

        it('flags Save & Continue so the controller returns to the form', () => {
            const form = renderForm();
            const m = mount(createInlineFormManager({}));

            m.submitForm('edit');

            expect(valueOf(form, 'back')).toBe('edit');
        });

        it('does not post when validation fails', () => {
            const form = renderForm();
            (window as unknown as { Nebula: unknown }).Nebula = { validateForm: () => false };
            const m = mount(createInlineFormManager({}));

            m.submitForm();

            expect(form.submit).not.toHaveBeenCalled();
        });

        it('reuses the back input rather than appending one per submit', () => {
            const form = renderForm();
            const m = mount(createInlineFormManager({}));

            m.submitForm('edit');
            m.submitForm('');

            expect(form.querySelectorAll('[name="back"]')).toHaveLength(1);
        });
    });

    describe('closeManager', () => {
        it('navigates back when the dialog was a deep link', () => {
            const href = vi.fn();
            Object.defineProperty(window, 'location', {
                value: { set href(v: string) { href(v); } },
                writable: true,
            });
            const m = mount(createInlineFormManager({ isEditing: true, backUrl: '/admin/variable/' }));

            m.closeManager();

            expect(href).toHaveBeenCalledWith('/admin/variable/');
        });

        it('just closes when opened in place', () => {
            const m = mount(createInlineFormManager({}));
            m.openModal();
            m.closeManager();
            expect(m.modalOpen).toBe(false);
        });
    });

    describe('confirmDelete', () => {
        it('asks through Nebula.confirm and posts with the form key when accepted', async () => {
            const confirm = vi.fn().mockResolvedValue(true);
            (window as unknown as { Nebula: unknown }).Nebula = { confirm };
            const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});
            const m = mount(createInlineFormManager({
                deleteUrl: '/admin/variable/delete/id/7/',
                formKey: 'abc123',
                labels: { deleteTitle: 'Delete this variable?' },
            }));

            await m.confirmDelete();

            expect(confirm.mock.calls[0]?.[0]).toMatchObject({ title: 'Delete this variable?', danger: true });
            const posted = Array.from(document.body.querySelectorAll('form')).pop();
            expect(posted?.action).toContain('/admin/variable/delete/id/7/');
            expect(posted?.querySelector<HTMLInputElement>('[name="form_key"]')?.value).toBe('abc123');
            expect(submit).toHaveBeenCalledOnce();
            submit.mockRestore();
        });

        it('posts nothing when declined', async () => {
            (window as unknown as { Nebula: unknown }).Nebula = { confirm: vi.fn().mockResolvedValue(false) };
            const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});
            const m = mount(createInlineFormManager({ deleteUrl: '/delete', formKey: 'k' }));

            await m.confirmDelete();

            expect(submit).not.toHaveBeenCalled();
            submit.mockRestore();
        });

        it('does nothing when the record cannot be deleted', async () => {
            const confirm = vi.fn();
            (window as unknown as { Nebula: unknown }).Nebula = { confirm };
            const m = mount(createInlineFormManager({}));

            await m.confirmDelete();

            expect(confirm).not.toHaveBeenCalled();
        });
    });

    /**
     * A JSON-driven form in this panel: no `name` attributes, no `defaultValue`,
     * values held in Alpine models. Both of the things the panel does to a form
     * — reset it and submit it — go through the DOM, and neither works here.
     */
    describe('with a Nebula form rather than a core one', () => {
        /** A model store over live field models, as fields/base.ts registers them. */
        function withModels(models: Record<string, { value: unknown }>) {
            const store = {
                snapshotAll: () =>
                    Object.fromEntries(Object.entries(models).map(([k, m]) => [k, m.value])),
                restoreAll: (snapshot: Record<string, unknown>) => {
                    for (const [k, v] of Object.entries(snapshot)) {
                        if (models[k]) models[k].value = v;
                    }
                },
                serializeAll: vi.fn(),
                validateAll: () => true,
            };
            (window as unknown as { Alpine: unknown }).Alpine = { store: () => store };
            return store;
        }

        /** The manager snapshots after Alpine has walked the tree. */
        const settle = () => Promise.resolve();

        it('resets to the loaded record instead of blanking it', async () => {
            const models = {
                'field:variable[code]': { value: 'nv_probe' },
                'field:variable[html_value]': { value: '<p>html body</p>' },
            };
            withModels(models);
            renderForm();
            const m = mount(createInlineFormManager({ isEditing: true }));
            m.init();
            await settle();

            models['field:variable[code]'].value = 'edited';
            models['field:variable[html_value]'].value = 'edited too';
            m.resetForm();

            expect(models['field:variable[code]'].value).toBe('nv_probe');
            expect(models['field:variable[html_value]'].value).toBe('<p>html body</p>');
        });

        it('blanks every field when the same form is reused to create', async () => {
            const models = {
                'field:variable[code]': { value: 'nv_probe' },
                'field:variable[stores]': { value: ['1', '2'] },
            };
            withModels(models);
            renderForm();
            const m = mount(createInlineFormManager({ isEditing: false }));
            m.init();
            await settle();

            m.openForCreate();

            expect(models['field:variable[code]'].value).toBe('');
            expect(models['field:variable[stores]'].value).toEqual([]);
        });

        it('serializes the models before submitting, or the POST is only the form key', async () => {
            const store = withModels({ 'field:variable[code]': { value: 'nv_probe' } });
            const form = renderForm();
            const m = mount(createInlineFormManager({ isEditing: true }));
            m.init();
            await settle();

            m.submitForm();

            expect(store.serializeAll).toHaveBeenCalledWith(form);
            expect(form.submit).toHaveBeenCalledOnce();
        });

        it('leaves a core form on the native reset, because it has real defaults', async () => {
            (window as unknown as { Alpine?: unknown }).Alpine = undefined;
            const form = renderForm({ code: 'stored_code' });
            const m = mount(createInlineFormManager({ isEditing: true }));
            m.init();
            await settle();

            form.querySelector<HTMLInputElement>('[name="variable[code]"]')!.value = 'typed';
            m.resetForm();

            expect(valueOf(form, 'variable[code]')).toBe('stored_code');
        });
    });
});
