import { beforeEach, describe, expect, it, vi } from 'vitest';
import { bootConfigDeepLink } from '../components/config-deep-link';

/**
 * The palette links a config GROUP, and Nebula renders every group as a collapsed <details>.
 * Landing on a closed accordion after searching for the setting inside it is the failure this
 * exists to prevent, so "the details is open" is the whole assertion.
 */

function render(): void {
    document.body.innerHTML = `
        <div class="nebula-config-group" id="row_sales_general">
            <details><summary>General</summary><input name="a"></details>
        </div>
        <div class="nebula-config-group" id="row_sales_gift_options">
            <details><summary>Gift Options</summary><input name="b"></details>
        </div>`;
}

function setHash(hash: string): void {
    window.location.hash = hash;
}

const openOf = (id: string): boolean | undefined =>
    document.getElementById(id)?.querySelector('details')?.open;

describe('bootConfigDeepLink', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        setHash('');
        Element.prototype.scrollIntoView = vi.fn();
    });

    it('opens the group the fragment names, and only that one', () => {
        render();
        setHash('#row_sales_gift_options');

        bootConfigDeepLink();

        expect(openOf('row_sales_gift_options')).toBe(true);
        expect(openOf('row_sales_general')).toBe(false);
    });

    it('scrolls to it after opening, so the offset is measured expanded', () => {
        render();
        setHash('#row_sales_gift_options');

        bootConfigDeepLink();

        expect(document.getElementById('row_sales_gift_options')!.scrollIntoView).toHaveBeenCalled();
    });

    it('responds to a later hash change, because the palette works on this page too', () => {
        render();
        bootConfigDeepLink();

        setHash('#row_sales_general');
        window.dispatchEvent(new Event('hashchange'));

        expect(openOf('row_sales_general')).toBe(true);
    });

    it('ignores a fragment that is not a config group', () => {
        render();
        setHash('#something-else');

        bootConfigDeepLink();

        expect(openOf('row_sales_gift_options')).toBe(false);
    });

    it('ignores a row_ fragment naming an element that is not a group', () => {
        document.body.innerHTML = `
            <div class="nebula-config-group" id="row_sales_general"><details></details></div>
            <div id="row_not_a_group"></div>`;
        setHash('#row_not_a_group');

        expect(() => bootConfigDeepLink()).not.toThrow();
        expect(openOf('row_sales_general')).toBe(false);
    });

    it('does nothing at all off the config page', () => {
        document.body.innerHTML = '<div id="row_sales_gift_options"></div>';
        setHash('#row_sales_gift_options');
        const add = vi.spyOn(window, 'addEventListener');

        bootConfigDeepLink();

        expect(add).not.toHaveBeenCalledWith('hashchange', expect.anything());
    });

    it('opens the group around a field row, marks the row and focuses its control', () => {
        document.body.innerHTML = `
            <div class="nebula-config-group" id="row_general_store_information">
                <details><summary>Store Information</summary>
                    <div class="nebula-config-field" id="row_general_store_information_name"><input id="general_store_information_name"></div>
                </details>
            </div>`;
        setHash('#row_general_store_information_name');

        bootConfigDeepLink();

        expect(openOf('row_general_store_information')).toBe(true);
        expect(document.getElementById('row_general_store_information_name')?.classList.contains('is-deep-link-target')).toBe(true);
        expect(document.activeElement?.id).toBe('general_store_information_name');
    });
});
