/**
 * The category tree's "discard unsaved changes?" guard.
 *
 * These tests exist because the guard shipped broken and nothing caught it
 * (OPEN-WAVES D27). It compared a `FormData` serialization of the category
 * form, and on that form every EAV attribute field renders as
 * `id="nebula-eav-<code>"` with **no name attribute** — the form engine
 * collects those values at submit rather than posting them as named controls.
 * `FormData` skips a nameless control, so typing in Name moved nothing and the
 * guard reported "clean" while an edit was pending.
 *
 * The second thing these pin is the fix that was tried first and rejected:
 * diffing the `nebulaModels` snapshot flagged an untouched page as dirty,
 * because fields keep settling after load (the WYSIWYG normalises its HTML).
 * So the signal is a trusted user event, and a synthetic one must not count.
 */

import { beforeEach, describe, expect, it } from 'vitest';
import { __categoryState } from '../components/catalog/category-nav-tree';

/**
 * The category edit form as the engine renders it: a couple of named controls,
 * and the attribute fields with an id but no name.
 */
function buildCategoryForm(): HTMLFormElement {
    const form = document.createElement('form');
    form.setAttribute('x-ref', 'nebulaEavForm');
    form.innerHTML = `
        <input type="hidden" name="form_key" value="abc123">
        <input type="hidden" name="entity_id" value="20">
        <input type="text" id="nebula-eav-name" value="Women">
        <input type="checkbox" id="nebula-eav-is_active" checked>
        <div id="nebula-eav-description" contenteditable="true">Hello</div>
    `;
    document.body.appendChild(form);
    return form;
}

/** A real keystroke, as opposed to a component dispatching one. */
function userEvent(type: string): Event {
    const event = new Event(type, { bubbles: true });
    Object.defineProperty(event, 'isTrusted', { value: true });
    return event;
}

describe('category unsaved-changes guard', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        __categoryState.reset();
    });

    it('sees an edit to a nameless EAV field — the case FormData could not', () => {
        const form = buildCategoryForm();
        __categoryState.watch();

        expect(__categoryState.isDirty()).toBe(false);

        const name = form.querySelector<HTMLInputElement>('#nebula-eav-name');
        name!.value = 'Women EDITED';
        name!.dispatchEvent(userEvent('input'));

        expect(__categoryState.isDirty()).toBe(true);
    });

    it('sees a toggle, which fires change rather than input', () => {
        const form = buildCategoryForm();
        __categoryState.watch();

        const toggle = form.querySelector<HTMLInputElement>('#nebula-eav-is_active');
        toggle!.checked = false;
        toggle!.dispatchEvent(userEvent('change'));

        expect(__categoryState.isDirty()).toBe(true);
    });

    it('sees typing in the WYSIWYG, which is a contenteditable and not a control', () => {
        const form = buildCategoryForm();
        __categoryState.watch();

        form.querySelector('#nebula-eav-description')!.dispatchEvent(userEvent('input'));

        expect(__categoryState.isDirty()).toBe(true);
    });

    it('ignores a synthetic event — the false positive that rejected value-diffing', () => {
        const form = buildCategoryForm();
        __categoryState.watch();

        // Alpine painting a model in, or Quill normalising its HTML on load.
        form
            .querySelector<HTMLInputElement>('#nebula-eav-name')!
            .dispatchEvent(new Event('input', { bubbles: true }));

        expect(__categoryState.isDirty()).toBe(false);
    });

    it('is clean again after the form is submitted, for Save & Continue', () => {
        const form = buildCategoryForm();
        __categoryState.watch();

        form.querySelector('#nebula-eav-name')!.dispatchEvent(userEvent('input'));
        expect(__categoryState.isDirty()).toBe(true);

        form.dispatchEvent(new Event('submit', { bubbles: true }));

        expect(__categoryState.isDirty()).toBe(false);
    });

    it('reports clean when there is no category form on the page', () => {
        __categoryState.watch();

        expect(__categoryState.isDirty()).toBe(false);
    });

    it('does not double-bind when watch runs twice', () => {
        const form = buildCategoryForm();
        __categoryState.watch();
        __categoryState.watch();

        expect(form.dataset.nebulaDirtyWatched).toBe('1');

        form.querySelector('#nebula-eav-name')!.dispatchEvent(userEvent('input'));
        expect(__categoryState.isDirty()).toBe(true);
    });
});
