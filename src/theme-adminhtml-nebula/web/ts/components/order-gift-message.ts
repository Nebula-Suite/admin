/**
 * nebulaOrderGiftMessage: save the gift message on the order view.
 *
 * Replaces core's `giftMessagesController.saveGiftMessage`, a Prototype call on the Save Gift
 * Message button that Nebula's button template drops. Posts to core's own save controller under
 * its `giftmessage[<order id>][...]` names, so core still validates and stores the message.
 */

export interface OrderGiftMessageConfig {
    saveUrl: string;
    orderId: number;
    values: { sender: string; recipient: string; message: string };
    savedMessage: string;
    failedMessage: string;
}

export interface OrderGiftMessageState {
    sender: string;
    recipient: string;
    message: string;
    busy: boolean;
    failed: boolean;
    status: string;
    save(): Promise<void>;
}

/**
 * @param config the save url, order id, current values and messages
 * @returns the Alpine component state
 */
export function createOrderGiftMessage(config: OrderGiftMessageConfig): OrderGiftMessageState {
    return {
        sender: config.values.sender,
        recipient: config.values.recipient,
        message: config.values.message,
        busy: false,
        failed: false,
        status: '',

        async save(this: OrderGiftMessageState): Promise<void> {
            if (this.busy) {
                return;
            }

            const key = `giftmessage[${config.orderId}]`;
            const body = new URLSearchParams({
                form_key: document.querySelector<HTMLInputElement>('[name=form_key]')?.value ?? '',
                [`${key}[type]`]: 'order',
                [`${key}[sender]`]: this.sender,
                [`${key}[recipient]`]: this.recipient,
                [`${key}[message]`]: this.message,
            });

            this.busy = true;
            try {
                const resp = await fetch(config.saveUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body,
                });
                this.failed = !resp.ok;
                this.status = resp.ok ? config.savedMessage : config.failedMessage;
            } catch (e) {
                console.error('[nebula] gift message save failed', e);
                this.failed = true;
                this.status = config.failedMessage;
            } finally {
                this.busy = false;
            }
        },
    };
}

export function registerOrderGiftMessage(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaOrderGiftMessage', (config: OrderGiftMessageConfig) => createOrderGiftMessage(config));
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
