/**
 * `nebulaGiftOptions` — save the gift messages on the order-create page.
 *
 * What this replaces: `Magento_Sales/order/create/giftmessage.js`, 347 lines across three
 * Prototype objects. A tooltip controller bound to per-item links, a popup with its own modal and
 * OK/Close buttons, and a save collector that copied values between a shared scratch form
 * (`current_item_giftmessage_*`) and per-item hidden forms, scraped every
 * `div[id^=gift_options_data_]`, and persisted through `order.loadArea(['items'], true, data)`.
 *
 * Almost all of that was machinery for the popup. Rendering the fields inline (see
 * order/create/gift-options.phtml) deletes the tooltip, the popup, the scratch form and the
 * copying, and what is left is one save.
 *
 * The `loadArea` half could not have been ported anyway: it is the legacy partial-render AJAX that
 * every other panel on this page stopped using, and phase 4.5 deleted the hidden DOM targets it
 * wrote into. This posts to a Nebula PRG controller through the same bridge the cart, picker and
 * method panels use, so the page updates in place the same way they do.
 *
 * Only the fields inside THIS panel are sent. postOrderCreateAjax already carries the address and
 * account panels' live values along (PostedQuoteData on the server), so a gift message save cannot
 * discard something the user is part way through typing elsewhere.
 */

import { postOrderCreateAjax } from '../util/order-create-ajax';

export interface GiftOptionsConfig {
    saveUrl?: string;
}

interface GiftOptionsState {
    saveUrl: string;
    save(this: GiftOptionsState & { $el: HTMLElement }): void;
}

const FIELD_PREFIX = 'giftmessage[';

/**
 * Every giftmessage[...] control this panel owns, as a flat name/value map.
 *
 * The prefix is matched in JS rather than with `[name^="giftmessage["]`, because the unescaped
 * bracket inside an attribute-value selector is legal to browsers but not to every DOM
 * implementation, and a selector that throws only under test is a bad trade for no gain.
 *
 * Empty values are kept on purpose: `GiftMessage\Model\Save::_saveOne()` deletes the row when
 * every field is blank, so dropping blanks would make clearing a message impossible.
 */
function collect(root: HTMLElement): Record<string, string> {
    const fields: Record<string, string> = {};

    root.querySelectorAll<HTMLInputElement | HTMLTextAreaElement>('input, textarea').forEach((field) => {
        if (field.disabled || !field.name.startsWith(FIELD_PREFIX)) return;
        fields[field.name] = field.value;
    });

    return fields;
}

export function registerGiftOptions(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaGiftOptions', (config: GiftOptionsConfig = {}) => ({
            saveUrl: config.saveUrl ?? '',

            save(this: GiftOptionsState & { $el: HTMLElement }): void {
                if (!this.saveUrl) return;
                void postOrderCreateAjax(this.saveUrl, collect(this.$el));
            },
        }));
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}

export const __testables = { collect };
