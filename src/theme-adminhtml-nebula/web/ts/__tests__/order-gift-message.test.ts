import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createOrderGiftMessage } from '../components/order-gift-message';

/**
 * The button replaces core's `giftMessagesController.saveGiftMessage`. What matters is that the
 * post carries core's own field names for the order, and that the status reflects the answer.
 */

const config = {
    saveUrl: '/save',
    orderId: 7,
    values: { sender: 'Ruud', recipient: 'Veronica', message: 'Happy birthday' },
    savedMessage: 'saved',
    failedMessage: 'failed',
};

describe('order gift message save', () => {
    beforeEach(() => {
        document.body.innerHTML = '<input name="form_key" value="abc">';
    });
    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('posts the fields under the order id', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true }));
        const state = createOrderGiftMessage(config);
        state.message = 'Congratulations';

        await state.save();

        const [url, init] = vi.mocked(fetch).mock.calls[0]!;
        const sent = new URLSearchParams(String(init?.body));
        expect(url).toBe('/save');
        expect(sent.get('form_key')).toBe('abc');
        expect(sent.get('giftmessage[7][type]')).toBe('order');
        expect(sent.get('giftmessage[7][sender]')).toBe('Ruud');
        expect(sent.get('giftmessage[7][message]')).toBe('Congratulations');
        expect(state.status).toBe('saved');
        expect(state.failed).toBe(false);
    });

    it('reports a refused save', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false }));
        const state = createOrderGiftMessage(config);

        await state.save();

        expect(state.failed).toBe(true);
        expect(state.status).toBe('failed');
        expect(state.busy).toBe(false);
    });

    it('reports a network error', async () => {
        vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('down')));
        vi.spyOn(console, 'error').mockImplementation(() => undefined);
        const state = createOrderGiftMessage(config);

        await state.save();

        expect(state.status).toBe('failed');
    });
});
