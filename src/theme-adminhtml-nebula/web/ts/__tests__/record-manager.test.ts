import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createRecordManager } from '../components/record-manager';

/**
 * Covers the behaviour that was duplicated in five .phtml files, in particular the
 * two things that were wrong in all five: injected HTML never being handed to Alpine,
 * and close-on-deep-link needing to navigate rather than hide.
 */

interface Refs {
    formContainer?: HTMLElement;
}

/** Attach the Alpine-provided bits the component expects at runtime. */
function mount(state: ReturnType<typeof createRecordManager>, refs: Refs = {}) {
    const s = state as unknown as {
        $refs: Refs;
        $nextTick: (fn: () => void) => void;
        $el?: HTMLElement;
    };
    s.$refs = refs;
    s.$nextTick = (fn: () => void) => fn();
    return state;
}

function container(): HTMLElement {
    const el = document.createElement('div');
    document.body.appendChild(el);
    return el;
}

describe('createRecordManager', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        (window as unknown as { Alpine?: unknown }).Alpine = { initTree: vi.fn() };
    });

    it('starts closed with the configured title', () => {
        const m = createRecordManager({ title: 'Edit rate' });
        expect(m.modalOpen).toBe(false);
        expect(m.modalTitle).toBe('Edit rate');
    });

    describe('handleTriggerClick', () => {
        const clickOn = (m: ReturnType<typeof createRecordManager>, href: string) => {
            const a = document.createElement('a');
            a.href = href;
            document.body.appendChild(a);
            const ev = new MouseEvent('click', { bubbles: true, cancelable: true });
            Object.defineProperty(ev, 'target', { value: a });
            m.handleTriggerClick(ev);
            return ev;
        };

        it('ignores links outside the manager route', () => {
            const m = mount(createRecordManager({ routeBasePath: '/admin/tax_rate' }));
            const spy = vi.spyOn(m, 'openFromUrl');
            const ev = clickOn(m, 'https://shop.test/admin/other/edit/id/1/');
            expect(ev.defaultPrevented).toBe(false);
            expect(spy).not.toHaveBeenCalled();
        });

        it('ignores in-route links that are not new or edit', () => {
            const m = mount(createRecordManager({ routeBasePath: '/admin/tax_rate' }));
            const spy = vi.spyOn(m, 'openFromUrl');
            const ev = clickOn(m, 'https://shop.test/admin/tax_rate/index/');
            expect(ev.defaultPrevented).toBe(false);
            expect(spy).not.toHaveBeenCalled();
        });

        it('intercepts an in-route edit link and opens it', () => {
            const m = mount(createRecordManager({ routeBasePath: '/admin/tax_rate' }));
            const spy = vi.spyOn(m, 'openFromUrl').mockResolvedValue(undefined);
            const ev = clickOn(m, 'https://shop.test/admin/tax_rate/edit/rate/7/');
            expect(ev.defaultPrevented).toBe(true);
            expect(spy).toHaveBeenCalledOnce();
        });

        it('does nothing when there is no routeBasePath to match against', () => {
            const m = mount(createRecordManager({}));
            const spy = vi.spyOn(m, 'openFromUrl');
            clickOn(m, 'https://shop.test/admin/tax_rate/edit/rate/7/');
            expect(spy).not.toHaveBeenCalled();
        });

        it('reads the url out of a core setLocation button, which has no href', () => {
            const m = mount(createRecordManager({ routeBasePath: '/admin/rating' }));
            const spy = vi.spyOn(m, 'openFromUrl').mockResolvedValue(undefined);
            const button = document.createElement('button');
            button.setAttribute('onclick', "setLocation('https://shop.test/admin/rating/new/')");
            document.body.appendChild(button);
            const ev = new MouseEvent('click', { bubbles: true, cancelable: true });
            Object.defineProperty(ev, 'target', { value: button });

            m.handleTriggerClick(ev);

            expect(ev.defaultPrevented).toBe(true);
            expect(spy).toHaveBeenCalledWith('https://shop.test/admin/rating/new/');
        });
    });

    describe('mapToModalUrl — rewriting leftover core links', () => {
        const legacy = {
            routeBasePath: '/admin/nebula_rating',
            legacyRouteBasePath: '/admin/review_rating',
            newUrl: 'https://shop.test/admin/nebula_rating/new/',
            editUrlTemplate: 'https://shop.test/admin/nebula_rating/edit/id/__ID__/',
        };

        it('sends a core new link to the nebula new url', () => {
            const m = mount(createRecordManager(legacy));
            expect(m.mapToModalUrl('https://shop.test/admin/review_rating/new/')).toBe(legacy.newUrl);
        });

        it('reads the id from a path segment', () => {
            const m = mount(createRecordManager(legacy));
            expect(m.mapToModalUrl('https://shop.test/admin/review_rating/edit/id/12/')).toBe(
                'https://shop.test/admin/nebula_rating/edit/id/12/',
            );
        });

        it('reads the id from a query param', () => {
            const m = mount(createRecordManager(legacy));
            expect(m.mapToModalUrl('https://shop.test/admin/review_rating/edit?id=12')).toBe(
                'https://shop.test/admin/nebula_rating/edit/id/12/',
            );
        });

        it('declines a core edit link with no id rather than opening a blank form', () => {
            const m = mount(createRecordManager(legacy));
            expect(m.mapToModalUrl('https://shop.test/admin/review_rating/edit/')).toBe('');
        });

        it('leaves other core routes alone', () => {
            const m = mount(createRecordManager(legacy));
            expect(m.mapToModalUrl('https://shop.test/admin/review_rating/index/')).toBe('');
        });
    });

    describe('hydrateForm', () => {
        it('hands the injected container to Alpine — the bug in all five copies', () => {
            const el = container();
            const m = mount(createRecordManager({}), { formContainer: el });
            el.innerHTML = '<div x-data="{}"></div>';

            m.hydrateForm();

            const alpine = (window as unknown as { Alpine: { initTree: ReturnType<typeof vi.fn> } }).Alpine;
            expect(alpine.initTree).toHaveBeenCalledWith(el);
        });

        it('replaces injected script nodes so they execute', () => {
            const el = container();
            const m = mount(createRecordManager({}), { formContainer: el });
            el.innerHTML = '<script data-marker="x">/* noop */</script>';
            const original = el.querySelector('script');

            m.hydrateForm();

            const after = el.querySelector('script');
            expect(after).not.toBeNull();
            // A fresh node, not the inert one innerHTML produced.
            expect(after).not.toBe(original);
            expect(after?.getAttribute('data-marker')).toBe('x');
        });

        it('strips the form own actions bar, which the modal already provides', () => {
            const el = container();
            const m = mount(createRecordManager({ stripSelectors: ['.nebula-form-actions-bar'] }), {
                formContainer: el,
            });
            el.innerHTML = '<div class="nebula-form-actions-bar"></div><form id="f"></form>';

            m.hydrateForm();

            expect(el.querySelector('.nebula-form-actions-bar')).toBeNull();
            expect(el.querySelector('#f')).not.toBeNull();
        });

        it('is a no-op without a form container', () => {
            const m = mount(createRecordManager({}), {});
            expect(() => m.hydrateForm()).not.toThrow();
        });
    });

    describe('applyPayload', () => {
        it('injects the html and copies the payload into state', () => {
            const el = container();
            const m = mount(createRecordManager({ newUrl: '/new' }), { formContainer: el });

            m.applyPayload({
                isEditing: true,
                title: 'Edit rate',
                description: 'desc',
                loadUrl: '/load/7',
                deleteUrl: '/delete/7',
                html: '<form id="rate-form"></form>',
            });

            expect(m.isEditing).toBe(true);
            expect(m.modalTitle).toBe('Edit rate');
            expect(m.currentLoadUrl).toBe('/load/7');
            expect(m.currentDeleteUrl).toBe('/delete/7');
            expect(el.querySelector('#rate-form')).not.toBeNull();
        });

        it('falls back to newUrl when the payload carries no loadUrl', () => {
            const el = container();
            const m = mount(createRecordManager({ newUrl: '/new' }), { formContainer: el });
            m.applyPayload({ html: '' });
            expect(m.currentLoadUrl).toBe('/new');
        });
    });

    describe('formElement', () => {
        it('finds the form by the configured selector', () => {
            const el = container();
            el.innerHTML = '<form id="rate-form"></form><form id="other"></form>';
            const m = mount(createRecordManager({ formSelector: '#rate-form' }), { formContainer: el });
            expect(m.formElement()?.id).toBe('rate-form');
        });

        it('returns null when the selector matches nothing', () => {
            const el = container();
            el.innerHTML = '<form id="other"></form>';
            const m = mount(createRecordManager({ formSelector: '#rate-form' }), { formContainer: el });
            expect(m.formElement()).toBeNull();
        });
    });

    describe('submitForm', () => {
        /** A JSON-driven form: no name attributes, values held in Alpine models. */
        function modelBackedForm(): HTMLFormElement {
            const el = container();
            el.innerHTML = '<form id="f" action="/save"><input name="form_key" value="k"><input id="code"></form>';
            return el.querySelector('form')!;
        }

        it('serializes Alpine models before posting, or every field saves empty', async () => {
            const form = modelBackedForm();
            const serializeAll = vi.fn((f: HTMLFormElement) => {
                const input = document.createElement('input');
                input.name = 'code';
                input.value = 'RULE-1';
                f.appendChild(input);
            });
            (window as unknown as { Alpine: unknown }).Alpine = {
                initTree: vi.fn(),
                store: () => ({ serializeAll }),
            };
            const fetchMock = vi.fn().mockResolvedValue({ json: () => Promise.resolve({ success: false }) });
            vi.stubGlobal('fetch', fetchMock);
            const m = mount(createRecordManager({ formSelector: '#f' }), {
                formContainer: form.parentElement as HTMLElement,
            });

            await m.submitForm();

            expect(serializeAll).toHaveBeenCalledWith(form);
            const body = fetchMock.mock.calls[0]?.[1]?.body as URLSearchParams;
            expect(body.get('code')).toBe('RULE-1');
            vi.unstubAllGlobals();
        });

        it('does not post when a model reports itself invalid', async () => {
            const form = modelBackedForm();
            (window as unknown as { Alpine: unknown }).Alpine = {
                initTree: vi.fn(),
                store: () => ({ serializeAll: vi.fn(), validateAll: () => false }),
            };
            const fetchMock = vi.fn();
            vi.stubGlobal('fetch', fetchMock);
            const m = mount(createRecordManager({ formSelector: '#f' }), {
                formContainer: form.parentElement as HTMLElement,
            });

            await m.submitForm();

            expect(fetchMock).not.toHaveBeenCalled();
            vi.unstubAllGlobals();
        });
    });

    describe('closeManager', () => {
        it('clears the error and closes when opened in place', () => {
            const m = mount(createRecordManager({}));
            m.errorMessage = 'boom';
            m.closeManager();
            expect(m.errorMessage).toBe('');
            expect(m.modalOpen).toBe(false);
        });

        it('leaves for the listing when the modal was a deep link', () => {
            const m = mount(createRecordManager({ redirectOnClose: true, indexUrl: '/admin/tax_rate/' }));
            // jsdom will not navigate, so just prove the intent is recorded.
            const spy = vi.fn();
            Object.defineProperty(window, 'location', {
                value: { set href(v: string) { spy(v); } },
                writable: true,
            });
            m.closeManager();
            expect(spy).toHaveBeenCalledWith('/admin/tax_rate/');
        });
    });

    describe('resetForm', () => {
        it('re-fetches the current load url', () => {
            const m = mount(createRecordManager({ loadUrl: '/load/7' }));
            const spy = vi.spyOn(m, 'openFromUrl').mockResolvedValue(undefined);
            m.resetForm();
            expect(spy).toHaveBeenCalledWith('/load/7');
        });

        it('does nothing when there is nothing to reload', () => {
            const m = mount(createRecordManager({}));
            const spy = vi.spyOn(m, 'openFromUrl');
            m.resetForm();
            expect(spy).not.toHaveBeenCalled();
        });
    });

    describe('confirmDelete', () => {
        it('does not ask when the record is new', async () => {
            const confirm = vi.fn();
            (window as unknown as { Nebula: unknown }).Nebula = { confirm };
            const m = mount(createRecordManager({ deleteUrl: '/delete/7' }));
            m.isEditing = false;
            await m.confirmDelete();
            expect(confirm).not.toHaveBeenCalled();
        });

        it('asks through Nebula.confirm, not window.confirm', async () => {
            const confirm = vi.fn().mockResolvedValue(false);
            (window as unknown as { Nebula: unknown }).Nebula = { confirm };
            const m = mount(createRecordManager({
                deleteUrl: '/delete/7',
                labels: { deleteTitle: 'Delete rate?', deleteMessage: 'Gone for good.' },
            }));
            m.isEditing = true;

            await m.confirmDelete();

            expect(confirm).toHaveBeenCalledOnce();
            expect(confirm.mock.calls[0]?.[0]).toMatchObject({
                title: 'Delete rate?',
                message: 'Gone for good.',
                danger: true,
            });
        });
    });
});
