import { beforeEach, describe, expect, it, vi } from 'vitest';
import { __testables } from '../components/order-gift-options';

const { collect } = __testables;

/**
 * The panel replaces a Prototype popup that copied values between a shared scratch form and
 * per-item hidden forms. The whole point of rendering inline is that there is nothing to copy, so
 * what matters here is that the save sends exactly the fields the panel owns, under core's own
 * `giftmessage[<id>][...]` names, and nothing else off the page.
 */

function render(): HTMLElement {
    document.body.innerHTML = `
        <form id="edit_form">
            <input name="order[billing_address][city]" value="Zwolle">
            <details class="nebula-gift-options">
                <input type="hidden" name="giftmessage[277][type]" value="main">
                <input name="giftmessage[277][sender]" value="Ruud">
                <input name="giftmessage[277][recipient]" value="Veronica">
                <textarea name="giftmessage[277][message]">Happy birthday</textarea>

                <input type="hidden" name="giftmessage[138][type]" value="item">
                <input name="giftmessage[138][sender]" value="Warehouse">
                <input name="giftmessage[138][recipient]" value="">
                <textarea name="giftmessage[138][message]"></textarea>
            </details>
        </form>`;
    return document.querySelector('.nebula-gift-options')!;
}

describe('gift options collect', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('sends every giftmessage field the panel owns', () => {
        expect(collect(render())).toEqual({
            'giftmessage[277][type]': 'main',
            'giftmessage[277][sender]': 'Ruud',
            'giftmessage[277][recipient]': 'Veronica',
            'giftmessage[277][message]': 'Happy birthday',
            'giftmessage[138][type]': 'item',
            'giftmessage[138][sender]': 'Warehouse',
            'giftmessage[138][recipient]': '',
            'giftmessage[138][message]': '',
        });
    });

    it('does not reach outside the panel', () => {
        expect(Object.keys(collect(render()))).not.toContain('order[billing_address][city]');
    });

    it('keeps empty values, because clearing a message is how you delete it', () => {
        // GiftMessage\Model\Save::_saveOne() deletes the row when every field is empty. Dropping
        // blank fields from the payload would make "clear this message" impossible.
        const collected = collect(render());
        expect(collected['giftmessage[138][message]']).toBe('');
    });

    it('sends the order-level type as main, not quote', () => {
        // getMappedType() maps main => quote and returns null for "quote", which _saveOne then
        // swallows silently. Getting this wrong saved nothing and reported success.
        expect(collect(render())['giftmessage[277][type]']).toBe('main');
    });

    it('skips disabled controls', () => {
        const root = render();
        root.querySelector<HTMLInputElement>('[name="giftmessage[277][sender]"]')!.disabled = true;
        expect(collect(root)).not.toHaveProperty('giftmessage[277][sender]');
    });
});
