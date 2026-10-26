import { beforeEach, describe, expect, it, vi } from 'vitest';
import { handleLegacyRowClick } from '../components/legacy-row-nav';

/**
 * Row navigation for legacy Widget\Grid tables. The guards are the point: this must not
 * hijack clicks meant for a control inside the row, nor fight a record manager that is
 * opening the same row in a dialog.
 */

let navigated: string[];

function clickIn(el: Element, init: MouseEventInit = {}): MouseEvent {
    const ev = new MouseEvent('click', { bubbles: true, cancelable: true, ...init });
    Object.defineProperty(ev, 'target', { value: el });
    return ev;
}

function row(url = '/admin/rating/edit/id/5/'): HTMLElement {
    document.body.innerHTML = `
        <table><tbody>
            <tr data-row-url="${url}">
                <td id="cell">code</td>
                <td><a id="link" href="/other">Edit</a></td>
                <td><input id="box" type="checkbox"></td>
                <td><button id="btn">Go</button></td>
            </tr>
            <tr id="plain"><td id="plaincell">no url</td></tr>
        </tbody></table>`;
    return document.querySelector('tr[data-row-url]') as HTMLElement;
}

describe('handleLegacyRowClick', () => {
    beforeEach(() => {
        navigated = [];
        Object.defineProperty(window, 'location', {
            value: { set href(v: string) { navigated.push(v); } },
            writable: true,
        });
    });

    it('navigates when a plain cell is clicked', () => {
        row();
        handleLegacyRowClick(clickIn(document.getElementById('cell')!));
        expect(navigated).toEqual(['/admin/rating/edit/id/5/']);
    });

    it.each(['link', 'box', 'btn'])('leaves clicks on the %s alone', (id) => {
        row();
        handleLegacyRowClick(clickIn(document.getElementById(id)!));
        expect(navigated).toEqual([]);
    });

    it('ignores rows without a url', () => {
        row();
        handleLegacyRowClick(clickIn(document.getElementById('plaincell')!));
        expect(navigated).toEqual([]);
    });

    it('yields to a handler that already claimed the event — that is how the modal wins', () => {
        row();
        const ev = clickIn(document.getElementById('cell')!);
        ev.preventDefault();
        handleLegacyRowClick(ev);
        expect(navigated).toEqual([]);
    });

    it.each([
        ['metaKey', { metaKey: true }],
        ['ctrlKey', { ctrlKey: true }],
        ['shiftKey', { shiftKey: true }],
    ])('leaves a %s click to the browser', (_name, init) => {
        row();
        handleLegacyRowClick(clickIn(document.getElementById('cell')!, init));
        expect(navigated).toEqual([]);
    });

    it('does not throw when the click has no target', () => {
        const ev = new MouseEvent('click');
        expect(() => handleLegacyRowClick(ev)).not.toThrow();
    });
});

describe('record manager interaction', () => {
    it('a data-row-url row reads as a trigger for the manager', async () => {
        const { createRecordManager } = await import('../components/record-manager');
        row('https://shop.test/admin/nebula_rating/edit/id/5/');
        const m = createRecordManager({ routeBasePath: '/admin/nebula_rating' });
        (m as unknown as { $nextTick: (fn: () => void) => void }).$nextTick = (fn) => fn();
        const spy = vi.spyOn(m, 'openFromUrl').mockResolvedValue(undefined);

        const ev = clickIn(document.getElementById('cell')!);
        m.handleTriggerClick(ev);

        expect(ev.defaultPrevented).toBe(true);
        expect(spy).toHaveBeenCalledWith('https://shop.test/admin/nebula_rating/edit/id/5/');
    });
});
