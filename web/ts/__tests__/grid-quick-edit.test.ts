import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    createGrid,
    hydrateInjectedForm,
    stripFormShellChrome,
    parseInlineEditResponse,
    parseQuickEditPanel,
    warnOnRaggedTable,
} from '../grid';
import type { GridConfig } from '../types';

/**
 * The quick-edit drawer, client half.
 *
 * The cases that carry weight are the ones about not losing or over-writing
 * work: only changed fields are posted, a rejected save keeps the drawer open,
 * and a dirty drawer asks before closing.
 */

const CONFIG: GridConfig = {
    formKey: 'fk',
    gridId: 'cms_block_listing',
    inlineEditUrl: '/admin/nebula/gridEdit/save',
    quickEditUrl: '/admin/nebula/gridEdit/panel',
};

/**
 * The panel endpoint's HTML: the form shell's own `<form>` holding the fields
 * as the hidden inputs serializeModels() would have written. Real Nebula fields
 * carry no `name` and live in Alpine models, so standing in for the serialize
 * step is what lets this run without Alpine.
 */
function panelHtml(fields: Record<string, string>): string {
    const inputs = Object.entries(fields)
        .map(([name, value]) =>
            `<input type="hidden" name="${name}" value="${value}" data-nebula-model="field:${name}">`)
        .join('');

    return `<form><div class="nebula-form-actions-bar">Save</div>${inputs}</form>`;
}

/** A grid wired to a fake drawer, with the panel endpoint stubbed. */
function grid(fields: Record<string, string> = {}) {
    const g = createGrid({ ...CONFIG });
    const container = document.createElement('div');
    const dialog = { showModal: vi.fn(), close: vi.fn() };

    g.$refs = {
        quickEditFields: container,
        quickEditDialog: dialog as unknown as HTMLElement,
    };
    g.$nextTick = (cb: () => void) => cb();

    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockResolvedValue({
        ok: true,
        json: async () => ({ success: true, html: panelHtml(fields) }),
    } as unknown as Response);

    return { g, container, dialog, fetchSpy };
}

function setFieldValue(container: HTMLElement, name: string, value: string): void {
    (container.querySelector(`input[name="${name}"]`) as HTMLInputElement).value = value;
}

beforeEach(() => {
    vi.restoreAllMocks();
    // serializeModels() goes through the Alpine store; the fake form already
    // holds the hidden inputs, so serialization is a no-op here.
    (window as unknown as { Alpine: unknown }).Alpine = {
        store: () => ({ serializeAll: () => {} }),
        initTree: vi.fn(),
    };
});

describe('quick edit — opening', () => {
    it('fetches the panel for the clicked row and shows the dialog', async () => {
        const { g, dialog, container, fetchSpy } = grid({ title: 'Old' });

        await g.openQuickEdit('7');

        const url = String(fetchSpy.mock.calls[0]?.[0]);
        expect(url).toContain('grid_id=cms_block_listing');
        expect(url).toContain('row_id=7');
        expect(dialog.showModal).toHaveBeenCalled();
        expect(g.editingRowId).toBe('7');
        expect(container.querySelector('form')).not.toBeNull();
    });

    /** The shell's header would otherwise sit above the drawer's own footer. */
    it('strips the form shell action bar from the injected markup', async () => {
        const { g, container } = grid({ title: 'Old' });

        await g.openQuickEdit('7');

        expect(container.querySelector('.nebula-form-actions-bar')).toBeNull();
    });

    it('snapshots the loaded values so a save can diff against them', async () => {
        const { g } = grid({ title: 'Old', identifier: 'old-id' });

        await g.openQuickEdit('7');

        expect(g.editOriginal).toEqual({ title: 'Old', identifier: 'old-id' });
        expect(g.isQuickEditDirty()).toBe(false);
    });

    it('reopening the same row does not refetch and lose typing', async () => {
        const { g, container, fetchSpy } = grid({ title: 'Old' });
        await g.openQuickEdit('7');
        setFieldValue(container, 'title', 'Half typ');

        await g.openQuickEdit('7');

        expect(fetchSpy).toHaveBeenCalledTimes(1);
        expect(g.isQuickEditDirty()).toBe(true);
    });

    /**
     * The row is clickable as a whole, and it contains controls that mean
     * something else. Reported from the browser: the Edit action opened the
     * drawer instead of the edit form, because the click bubbled to the row.
     */
    it('ignores a click that landed on the Edit action', async () => {
        const { g, fetchSpy } = grid({ title: 'Old' });
        const row = document.createElement('tr');
        const button = document.createElement('button');
        row.appendChild(button);

        await g.openQuickEdit('7', { target: button } as unknown as MouseEvent);

        expect(fetchSpy).not.toHaveBeenCalled();
        expect(g.editingRowId).toBeNull();
    });

    it('ignores a click on the mass-action checkbox', async () => {
        const { g, fetchSpy } = grid({ title: 'Old' });
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';

        await g.openQuickEdit('7', { target: checkbox } as unknown as MouseEvent);

        expect(fetchSpy).not.toHaveBeenCalled();
    });

    it('still opens on a click in an ordinary cell', async () => {
        const { g, fetchSpy } = grid({ title: 'Old' });
        const cell = document.createElement('td');

        await g.openQuickEdit('7', { target: cell } as unknown as MouseEvent);

        expect(fetchSpy).toHaveBeenCalled();
        expect(g.editingRowId).toBe('7');
    });

    it('surfaces a panel failure instead of an empty drawer', async () => {
        const { g, fetchSpy } = grid();
        fetchSpy.mockResolvedValue({
            ok: true,
            json: async () => ({ success: false, message: 'Nothing on this row is editable.' }),
        } as unknown as Response);

        await g.openQuickEdit('7');

        expect(g.quickEditError).toBe('Nothing on this row is editable.');
        expect(g.quickEditLoading).toBe(false);
    });
});

describe('quick edit — saving', () => {
    afterEach(() => vi.restoreAllMocks());

    /**
     * The server merges rather than replaces, so an untouched field in the
     * payload is a write nobody asked for. On a row two admins are both editing
     * it is the difference between their edits coexisting and one clobbering
     * the other.
     */
    it('posts only the fields that changed', async () => {
        const { g, container, fetchSpy } = grid({ title: 'Old', identifier: 'old-id' });
        await g.openQuickEdit('7');
        setFieldValue(container, 'title', 'New');

        vi.spyOn(g, 'navigate').mockImplementation(() => {});
        fetchSpy.mockResolvedValue({
            ok: true,
            json: async () => ({ success: true, values: {} }),
        } as unknown as Response);

        await g.saveQuickEdit();

        const body = fetchSpy.mock.calls[1]?.[1]?.body as URLSearchParams;
        expect(JSON.parse(body.get('data') ?? '{}')).toEqual({ title: 'New' });
        expect(body.get('row_id')).toBe('7');
    });

    /**
     * Magento's admin form-key validator reads `form_key` as a request param;
     * inside a JSON body it is invisible and the POST comes back as a dashboard
     * redirect with status 200.
     */
    it('posts form-encoded with the form key', async () => {
        const { g, container, fetchSpy } = grid({ title: 'Old' });
        await g.openQuickEdit('7');
        setFieldValue(container, 'title', 'New');
        vi.spyOn(g, 'navigate').mockImplementation(() => {});
        fetchSpy.mockResolvedValue({
            ok: true,
            json: async () => ({ success: true }),
        } as unknown as Response);

        await g.saveQuickEdit();

        const body = fetchSpy.mock.calls[1]?.[1]?.body as URLSearchParams;
        expect(body.get('form_key')).toBe('fk');
        expect(fetchSpy.mock.calls[1]?.[1]?.headers).toMatchObject({
            'Content-Type': 'application/x-www-form-urlencoded',
        });
    });

    it('saving an unchanged drawer closes it without a write', async () => {
        const { g, dialog, fetchSpy } = grid({ title: 'Old' });
        await g.openQuickEdit('7');

        await g.saveQuickEdit();

        expect(fetchSpy).toHaveBeenCalledTimes(1);
        expect(dialog.close).toHaveBeenCalled();
        expect(g.editingRowId).toBeNull();
    });

    /**
     * Throwing away what someone typed in order to show them why it was
     * rejected is its own bug.
     */
    it('a rejected save keeps the drawer open with the typing intact', async () => {
        const { g, container, dialog, fetchSpy } = grid({ title: 'Old' });
        await g.openQuickEdit('7');
        setFieldValue(container, 'title', '');
        fetchSpy.mockResolvedValue({
            ok: true,
            json: async () => ({ success: false, errors: { title: 'This is a required field.' } }),
        } as unknown as Response);

        await g.saveQuickEdit();

        expect(g.editingRowId).toBe('7');
        expect(dialog.close).not.toHaveBeenCalled();
        expect(g.quickEditError).toBe('This is a required field.');
    });

    it('a network failure does not leave the drawer stuck saving', async () => {
        const { g, container, fetchSpy } = grid({ title: 'Old' });
        await g.openQuickEdit('7');
        setFieldValue(container, 'title', 'New');
        fetchSpy.mockRejectedValue(new Error('offline'));

        await g.saveQuickEdit();

        expect(g.quickEditSaving).toBe(false);
        expect(g.editingRowId).toBe('7');
    });
});

describe('quick edit — closing', () => {
    it('a clean drawer closes without asking', async () => {
        const { g, dialog } = grid({ title: 'Old' });
        // The admin's own dialog since #90, so the spy is on Nebula.confirm.
        const confirmSpy = vi.fn().mockResolvedValue(true);
        window.Nebula = { ...(window.Nebula ?? {}), confirm: confirmSpy };
        await g.openQuickEdit('7');

        await g.closeQuickEdit();

        expect(confirmSpy).not.toHaveBeenCalled();
        expect(dialog.close).toHaveBeenCalled();
        expect(g.editingRowId).toBeNull();
    });

    it('a dirty drawer asks first, and stays open when refused', async () => {
        const { g, container, dialog } = grid({ title: 'Old' });
        const confirmSpy = vi.fn().mockResolvedValue(false);
        window.Nebula = { ...(window.Nebula ?? {}), confirm: confirmSpy };
        await g.openQuickEdit('7');
        setFieldValue(container, 'title', 'New');

        await g.closeQuickEdit();

        expect(confirmSpy).toHaveBeenCalled();
        expect(dialog.close).not.toHaveBeenCalled();
        expect(g.editingRowId).toBe('7');
    });

    it('a dirty drawer closes when the discard is accepted', async () => {
        const { g, container, dialog } = grid({ title: 'Old' });
        window.Nebula = { ...(window.Nebula ?? {}), confirm: vi.fn().mockResolvedValue(true) };
        await g.openQuickEdit('7');
        setFieldValue(container, 'title', 'New');

        await g.closeQuickEdit();

        expect(dialog.close).toHaveBeenCalled();
        expect(g.editingRowId).toBeNull();
    });
});

describe('parseQuickEditPanel', () => {
    it('treats a non-object as a failure', () => {
        expect(parseQuickEditPanel('nope')).toEqual({ success: false, html: '' });
    });

    it('requires success to be exactly true and html to be a string', () => {
        expect(parseQuickEditPanel({ success: true, html: 42 }).html).toBe('');
        expect(parseQuickEditPanel({ success: 'true', html: '<p>' }).success).toBe(false);
    });
});

describe('hydrateInjectedForm', () => {
    /**
     * innerHTML does not execute <script>, and without initTree every
     * Alpine-driven field stays inert — a multiselect falls back to a native
     * select, a WYSIWYG to a bare textarea.
     */
    it('re-runs scripts and hands the container to Alpine', () => {
        const initTree = vi.fn();
        (window as unknown as { Alpine: unknown }).Alpine = { store: () => ({}), initTree };
        const container = document.createElement('div');
        container.innerHTML = '<script data-x="1"></script><p>field</p>';

        hydrateInjectedForm(container);

        expect(initTree).toHaveBeenCalledWith(container);
        expect(container.querySelector('script')?.getAttribute('data-x')).toBe('1');
    });

    it('is a no-op with no container', () => {
        expect(() => hydrateInjectedForm(undefined)).not.toThrow();
    });
});

describe('parseInlineEditResponse', () => {
    it('treats a non-object as a failure rather than a silent success', () => {
        expect(parseInlineEditResponse('nope')).toEqual({ success: false, errors: {} });
        expect(parseInlineEditResponse(null)).toEqual({ success: false, errors: {} });
    });

    it('keeps only string field errors', () => {
        const parsed = parseInlineEditResponse({
            success: false,
            errors: { title: 'Required', bogus: { nested: true }, n: 5 },
        });

        expect(parsed.errors).toEqual({ title: 'Required' });
    });

    it('requires success to be exactly true', () => {
        expect(parseInlineEditResponse({ success: 'true' }).success).toBe(false);
        expect(parseInlineEditResponse({ success: 1 }).success).toBe(false);
        expect(parseInlineEditResponse({ success: true }).success).toBe(true);
    });
});

describe('warnOnRaggedTable', () => {
    /** Built node by node rather than from an HTML string: happy-dom's table
     *  parsing differs from a browser's, and this function's job is counting
     *  cells, not exercising a parser. */
    function table(rows: number[], colspanRows: number[] = []): HTMLElement {
        const root = document.createElement('div');
        const el = document.createElement('table');
        rows.forEach((cells, i) => {
            const tr = document.createElement('tr');
            for (let c = 0; c < cells; c += 1) {
                const td = document.createElement('td');
                if (colspanRows.includes(i)) td.setAttribute('colspan', '9');
                tr.appendChild(td);
            }
            el.appendChild(tr);
        });
        root.appendChild(el);
        return root;
    }

    it('says nothing when every row has the same cell count', () => {
        const spy = vi.spyOn(console, 'error').mockImplementation(() => {});

        warnOnRaggedTable(table([3, 3, 3]));

        expect(spy).not.toHaveBeenCalled();
    });

    /**
     * The bug this exists for: a column added to the header and body but not
     * the filter row renders fine and breaks the column widths silently.
     */
    it('names the mismatch when one row is short', () => {
        const spy = vi.spyOn(console, 'error').mockImplementation(() => {});

        warnOnRaggedTable(table([3, 3, 2]));

        expect(spy).toHaveBeenCalledOnce();
        expect(String(spy.mock.calls[0]?.[0])).toContain('rows disagree on cell count');
    });

    it('does not count a full-width empty-state row as a mismatch', () => {
        const spy = vi.spyOn(console, 'error').mockImplementation(() => {});

        warnOnRaggedTable(table([2, 2, 1], [2]));

        expect(spy).not.toHaveBeenCalled();
    });

    it('is a no-op when the grid has no table', () => {
        expect(() => warnOnRaggedTable(document.createElement('div'))).not.toThrow();
        expect(() => warnOnRaggedTable(undefined)).not.toThrow();
    });
});

describe('stripFormShellChrome', () => {
    /**
     * The panel renders a whole Nebula form, header and all — that is what
     * reusing the form layer buys. Inside a drawer that header is a second
     * title and a second Save above the drawer's own.
     */
    it('removes the shell action bar and leaves the fields and form', () => {
        const container = document.createElement('div');
        const form = document.createElement('form');
        form.innerHTML = '<div class="nebula-form-actions-bar">Save</div><input id="nebula-field-title">';
        container.appendChild(form);

        stripFormShellChrome(container);

        expect(container.querySelector('.nebula-form-actions-bar')).toBeNull();
        expect(container.querySelector('#nebula-field-title')).not.toBeNull();
        expect(container.querySelector('form')).not.toBeNull();
    });

    it('is a no-op with no container', () => {
        expect(() => stripFormShellChrome(undefined)).not.toThrow();
    });
});
