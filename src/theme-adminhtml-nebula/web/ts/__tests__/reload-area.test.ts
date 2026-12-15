import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { installReloadArea, reloadArea } from '../components/reload-area';

/**
 * The contract this has to keep is core's, because the controllers on the other end
 * are core's: the same fields, the same `isAjax=true`, the same two JSON branches.
 */

let fetchMock: ReturnType<typeof vi.fn>;

/**
 * @param {string} body What the server returns.
 * @param {boolean} ok HTTP success.
 * @returns {void}
 */
function respondWith(body: string, ok = true): void {
    fetchMock.mockResolvedValue({
        ok,
        status: ok ? 200 : 500,
        text: () => Promise.resolve(body),
    } as Response);
}

beforeEach(() => {
    document.body.innerHTML = `
        <input type="hidden" name="form_key" value="KEY123">
        <div id="area">
            <input name="items[1]" value="4">
            <select name="mode"><option value="a" selected>a</option><option value="b">b</option></select>
            <input name="skipped" value="x" disabled>
            <input type="checkbox" name="box" value="1">
            <textarea name="note">hi</textarea>
        </div>`;
    fetchMock = vi.fn();
    vi.stubGlobal('fetch', fetchMock);
    (window as unknown as { nebulaToast?: unknown }).nebulaToast = vi.fn();
});

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('reloadArea', () => {
    it('posts only the area\'s own enabled controls, plus the form key', async () => {
        respondWith('<p>new</p>');
        await reloadArea(document.getElementById('area')!, '/admin/update');

        const body = new URLSearchParams(fetchMock.mock.calls[0]![1].body as string);
        expect(body.get('items[1]')).toBe('4');
        expect(body.get('mode')).toBe('a');
        expect(body.get('note')).toBe('hi');
        expect(body.get('form_key')).toBe('KEY123');
        // Disabled controls and unchecked boxes are what a real submit would omit.
        expect(body.has('skipped')).toBe(false);
        expect(body.has('box')).toBe(false);
    });

    it('appends core\'s isAjax marker, respecting an existing query string', async () => {
        respondWith('x');
        await reloadArea(document.getElementById('area')!, '/admin/update');
        expect(fetchMock.mock.calls[0]![0]).toBe('/admin/update?isAjax=true');

        respondWith('x');
        await reloadArea(document.getElementById('area')!, '/admin/update?a=1');
        expect(fetchMock.mock.calls[1]![0]).toBe('/admin/update?a=1&isAjax=true');
    });

    it('replaces the area with an HTML response', async () => {
        respondWith('<p id="fresh">new</p>');
        await reloadArea(document.getElementById('area')!, '/admin/update');

        expect(document.getElementById('fresh')).not.toBeNull();
    });

    it('reports a JSON error instead of replacing the area', async () => {
        respondWith(JSON.stringify({ error: true, message: 'Qty too high.' }));
        await reloadArea(document.getElementById('area')!, '/admin/update');

        expect(window.nebulaToast).toHaveBeenCalledWith('error', 'Qty too high.');
        expect(document.getElementById('area')!.innerHTML).toContain('items[1]');
    });

    it('follows an expired-session redirect', async () => {
        respondWith(JSON.stringify({ ajaxExpired: 1, ajaxRedirect: '/admin/login' }));
        const href = vi.fn();
        Object.defineProperty(window, 'location', {
            value: { set href(v: string) { href(v); } },
            writable: true,
        });

        await reloadArea(document.getElementById('area')!, '/admin/update');
        expect(href).toHaveBeenCalledWith('/admin/login');
    });

    /**
     * Core's Ajax.Request had no onFailure for this call, so a 500 left the button
     * looking like it had worked. That silence is the bug class, not a detail.
     */
    it('says so when the server fails, and leaves the area alone', async () => {
        respondWith('boom', false);
        await reloadArea(document.getElementById('area')!, '/admin/update');

        expect(window.nebulaToast).toHaveBeenCalled();
        expect(document.getElementById('area')!.innerHTML).toContain('items[1]');
    });

    it('says so when the request never completes', async () => {
        fetchMock.mockRejectedValue(new Error('offline'));
        await reloadArea(document.getElementById('area')!, '/admin/update');

        expect(window.nebulaToast).toHaveBeenCalled();
    });
});

describe('installReloadArea', () => {
    /**
     * Delegated on purpose: every one of these buttons sits inside the region it
     * replaces, so a directly-bound listener would be destroyed by the first use.
     */
    it('binds a trigger that did not exist at install time', async () => {
        installReloadArea();
        respondWith('<p id="after">ok</p>');

        const btn = document.createElement('button');
        btn.setAttribute('data-nebula-reload-area', 'area');
        btn.setAttribute('data-nebula-reload-url', '/admin/update');
        document.getElementById('area')!.appendChild(btn);

        btn.click();
        await vi.waitFor(() => expect(document.getElementById('after')).not.toBeNull());
    });

    it('ignores a trigger whose area is not on the page', async () => {
        installReloadArea();
        const btn = document.createElement('button');
        btn.setAttribute('data-nebula-reload-area', 'nope');
        btn.setAttribute('data-nebula-reload-url', '/admin/update');
        document.body.appendChild(btn);

        btn.click();
        expect(fetchMock).not.toHaveBeenCalled();
    });
});
