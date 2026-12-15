import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { registerRecordSelector, displayOf } from '../components/record-selector';

/**
 * The shared record picker: the rows it renders from the search endpoint, the filters it sends,
 * and what it tells the host on a pick. The trigger must name the record by its number, never by
 * the entity id the host loads it with.
 */

const ROW = {
    id: '196',
    label: '000000196',
    number: '000000196',
    customer: 'Emma de Vries',
    email: 'emma@example.com',
    guest: false,
    date: 'Nov 21, 2026',
    store: 'Default Store View',
    status: 'pending',
    status_label: 'Pending',
    tone: 'warning',
    total: '€84.50',
};

/** @returns The snippet's markup, as record_selector.phtml renders it, inside a host on store 3. */
function mount(): HTMLElement {
    document.body.innerHTML = `
        <div data-record-store-id="3">
          <div data-nebula-record-selector data-search-url="/search" data-entity-type="order"
               data-record-value="" data-record-noun="Order" data-guest-label="Guest"
               data-summary="Newest first · %1 of %2" data-option-testid="email-record-option">
            <button type="button" data-record-trigger data-testid="email-record-pick">
              <span data-record-button-label>Load from record</span>
              <span data-record-current hidden></span>
            </button>
            <dialog data-record-dialog>
              <input type="search" data-record-query>
              <select data-record-store hidden><option value="0">All store views</option></select>
              <select data-record-status hidden><option value="">Any status</option></select>
              <div data-record-suggestions hidden><div data-record-suggestion-list></div></div>
              <p data-record-empty>No records found.</p>
              <table data-record-table hidden><tbody data-record-results></tbody></table>
              <footer data-record-summary hidden></footer>
            </dialog>
          </div>
        </div>`;
    return document.querySelector<HTMLElement>('[data-nebula-record-selector]')!;
}

let fetchMock: ReturnType<typeof vi.fn>;

beforeAll(() => {
    registerRecordSelector();
});

beforeEach(() => {
    fetchMock = vi.fn(async () => ({
        json: async () => ({
            items: [ROW, { ...ROW, id: '195', number: '000000195', label: '000000195', guest: true, customer: 'Lars Jansen' }],
            total: 196,
            filters: {
                stores: [{ value: '1', label: 'Default Store View' }, { value: '3', label: 'Deutsch' }],
                statuses: [{ value: 'pending', label: 'Pending' }],
            },
        }),
    }));
    vi.stubGlobal('fetch', fetchMock);
    HTMLDialogElement.prototype.showModal ??= function (this: HTMLDialogElement) {
        this.setAttribute('open', '');
    };
    HTMLDialogElement.prototype.close ??= function (this: HTMLDialogElement) {
        this.removeAttribute('open');
    };
});

/** Wait until the open picker has rendered its rows. */
async function settle(): Promise<void> {
    await vi.waitFor(() => {
        expect(document.querySelectorAll('tbody tr').length).toBeGreaterThan(0);
    });
}

describe('record selector', () => {
    it('asks for the host store view and renders one row per record with its columns', async () => {
        const root = mount();
        root.querySelector<HTMLElement>('[data-record-trigger]')!.click();
        await settle();

        const url = String(fetchMock.mock.calls[0]?.[0]);
        expect(url).toContain('entityType=order');
        expect(url).toContain('store=3');

        const rows = [...root.querySelectorAll('tbody tr')] as HTMLTableRowElement[];
        expect(rows).toHaveLength(2);
        expect(rows[0]!.querySelector('[data-testid="email-record-option"]')!.textContent).toBe('000000196');
        expect(rows[0]!.querySelector('.nebula-record-email')!.textContent).toBe('emma@example.com');
        expect(rows[0]!.querySelector('.nebula-chip-warning')!.textContent).toBe('Pending');
        expect(rows[0]!.querySelector('.nebula-record-total')!.textContent).toBe('€84.50');
        expect(rows[1]!.querySelector('.nebula-record-name')!.textContent).toBe('Guest · Lars Jansen');
        expect(root.querySelector('[data-record-summary]')!.textContent).toBe('Newest first · 2 of 196');

        const store = root.querySelector<HTMLSelectElement>('[data-record-store]')!;
        expect(store.hidden).toBe(false);
        expect(store.value).toBe('3');
    });

    it('offers suggested test records that pick like a row, and hides them once searching', async () => {
        fetchMock.mockImplementation(async (url: string) => ({
            json: async () => ({
                items: [ROW],
                total: 1,
                suggestions: String(url).includes('q=emma')
                    ? []
                    : [{ key: 'guest', label: 'Guest checkout', row: { ...ROW, id: '195', number: '000000195', label: '000000195' } }],
            }),
        }));
        const root = mount();
        root.querySelector<HTMLElement>('[data-record-trigger]')!.click();
        await settle();

        const group = root.querySelector<HTMLElement>('[data-record-suggestions]')!;
        const chip = group.querySelector<HTMLElement>('[data-testid="email-record-suggestion"]')!;
        expect(group.hidden).toBe(false);
        expect(chip.textContent).toBe('Guest checkout000000195');

        const picked = vi.fn();
        root.addEventListener('nebula:record-selected', (e) => picked((e as CustomEvent).detail));
        chip.click();
        expect(picked).toHaveBeenCalledWith({ id: '195', label: '000000195', display: 'Order 000000195 · Emma de Vries' });

        root.querySelector<HTMLElement>('[data-record-trigger]')!.click();
        const input = root.querySelector<HTMLInputElement>('[data-record-query]')!;
        input.value = 'emma';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        await vi.waitFor(() => expect(group.hidden).toBe(true));
    });

    it('sends the status filter when it changes', async () => {
        const root = mount();
        root.querySelector<HTMLElement>('[data-record-trigger]')!.click();
        await settle();

        const status = root.querySelector<HTMLSelectElement>('[data-record-status]')!;
        status.value = 'pending';
        status.dispatchEvent(new Event('change', { bubbles: true }));
        await vi.waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(2));

        expect(String(fetchMock.mock.calls.at(-1)![0])).toContain('status=pending');
    });

    it('announces the pick and shows the number, never the entity id, on the trigger', async () => {
        const root = mount();
        const picked = vi.fn();
        root.parentElement!.addEventListener('nebula:record-selected', (e) => picked((e as CustomEvent).detail));

        root.querySelector<HTMLElement>('[data-record-trigger]')!.click();
        await settle();
        root.querySelector<HTMLElement>('[data-testid="email-record-option"]')!.click();

        expect(picked).toHaveBeenCalledWith({
            id: '196',
            label: '000000196',
            display: 'Order 000000196 · Emma de Vries',
        });
        const current = root.querySelector<HTMLElement>('[data-record-current]')!;
        expect(current.hidden).toBe(false);
        expect(current.textContent).toBe('Order 000000196 · Emma de Vries');
        expect(root.querySelector<HTMLElement>('[data-record-button-label]')!.hidden).toBe(true);
    });

    it('names a customer row by the customer', () => {
        const root = mount();
        expect(displayOf(root, { id: '2', label: 'Cian <c@x>', customer: 'Cian Cullen', email: 'c@x' })).toBe('Cian Cullen');
    });
});
