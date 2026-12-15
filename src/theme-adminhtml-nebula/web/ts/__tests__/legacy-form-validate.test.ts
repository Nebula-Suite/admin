import { beforeEach, describe, expect, it, vi } from 'vitest';
import { installLegacyFormValidate } from '../components/legacy-form-validate';

/**
 * The behaviour that matters is the one the credit memo had and the other two sales screens did
 * not: a field that fails inside a collapsed <details> has to be revealed, or the form refuses to
 * submit and never says why.
 */

interface TestWindow {
    Nebula?: { validateForm?: (form: HTMLFormElement) => boolean; developerMode?: boolean };
}

const w = window as unknown as TestWindow;

/** A core-shaped form: a collapsed section with a field inside it. */
function renderForm(optIn = true): HTMLFormElement {
    document.body.innerHTML = `
        <div ${optIn ? 'data-nebula-legacy-validate' : ''}>
        <form id="edit_form">
            <details class="details">
                <summary>Refund totals</summary>
                <input name="adjustment" data-validate="required">
            </details>
            <button type="submit">Refund</button>
        </form>
        </div>`;
    return document.querySelector('form')!;
}

/** validateForm's own side effect: it marks failed fields before returning false. */
function failing(field: string): () => boolean {
    return () => {
        document.querySelector(`[name="${field}"]`)!.classList.add('nebula-field-error');
        return false;
    };
}

function submit(form: HTMLFormElement): Event {
    const event = new Event('submit', { bubbles: true, cancelable: true });
    form.dispatchEvent(event);
    return event;
}

describe('installLegacyFormValidate', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        delete w.Nebula;
        installLegacyFormValidate();
        Element.prototype.scrollIntoView = vi.fn();
    });

    it('lets a valid form submit', () => {
        const form = renderForm();
        w.Nebula = { validateForm: vi.fn().mockReturnValue(true) };
        expect(submit(form).defaultPrevented).toBe(false);
    });

    it('blocks submit when validation fails', () => {
        const form = renderForm();
        w.Nebula = { validateForm: failing('adjustment') };
        expect(submit(form).defaultPrevented).toBe(true);
    });

    it('opens the details holding the failed field', () => {
        const form = renderForm();
        w.Nebula = { validateForm: failing('adjustment') };

        const details = form.querySelector('details')!;
        expect(details.open).toBe(false);

        submit(form);

        expect(details.open).toBe(true);
    });

    it('puts the user on the first error after revealing it', () => {
        const form = renderForm();
        w.Nebula = { validateForm: failing('adjustment') };
        const field = form.querySelector<HTMLInputElement>('[name="adjustment"]')!;
        const focus = vi.spyOn(field, 'focus');

        submit(form);

        expect(focus).toHaveBeenCalled();
        expect(field.scrollIntoView).toHaveBeenCalled();
    });

    it('opts in from an ancestor, because core owns the form tag', () => {
        const form = renderForm();
        w.Nebula = { validateForm: failing('adjustment') };
        expect(form.hasAttribute('data-nebula-legacy-validate')).toBe(false);
        expect(submit(form).defaultPrevented).toBe(true);
    });

    it('ignores a form that has not opted in', () => {
        const form = renderForm(false);
        const validateForm = vi.fn().mockReturnValue(false);
        w.Nebula = { validateForm };

        expect(submit(form).defaultPrevented).toBe(false);
        expect(validateForm).not.toHaveBeenCalled();
    });

    it('fails open when the validator is missing, rather than trapping the user', () => {
        const form = renderForm();
        expect(submit(form).defaultPrevented).toBe(false);
    });

    /**
     * Failing open is correct. Failing open in SILENCE is the bug — a bundle that did not load
     * looks exactly like one that did from this seam, and the only symptom is invalid input
     * reaching the controller. The submit must still go through while it says so.
     */
    it('says it failed open, in developer mode, without blocking the submit', () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        const form = renderForm();
        w.Nebula = { developerMode: true };

        expect(submit(form).defaultPrevented).toBe(false);
        expect(warn).toHaveBeenCalledTimes(1);
        expect(String(warn.mock.calls[0]?.[0])).toContain('[fail-open]');
        expect(String(warn.mock.calls[0]?.[0])).toContain('#edit_form');
        warn.mockRestore();
    });

    it('says it once per form, not once per submit', () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        const form = renderForm();
        w.Nebula = { developerMode: true };

        submit(form);
        submit(form);
        submit(form);

        expect(warn).toHaveBeenCalledTimes(1);
        warn.mockRestore();
    });

    /** A merchant cannot act on it, so a merchant must not see it. */
    it('says nothing outside developer mode', () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        const form = renderForm();
        w.Nebula = { developerMode: false };

        expect(submit(form).defaultPrevented).toBe(false);
        expect(warn).not.toHaveBeenCalled();
        warn.mockRestore();
    });
});
