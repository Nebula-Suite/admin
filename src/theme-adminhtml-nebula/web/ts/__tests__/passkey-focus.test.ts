/**
 * The passkey sign in buttons are disabled while the browser prompt is open, which drops keyboard
 * focus to the page. Both have to take it back when the prompt is cancelled.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const MODULE = resolve(__dirname, '../../../../module-nebula-passkey/view');
const STOREFRONT = resolve(MODULE, 'frontend/web/js/passkey-login.js');
const ADMIN = resolve(MODULE, 'adminhtml/templates/login/passkey-button.phtml');

/** @returns A WebAuthn cancellation, as the browser rejects with. */
const cancelled = (): Error => Object.assign(new Error('cancelled'), { name: 'NotAllowedError' });

/** @returns Resolves after the pending promise chain has run. */
const settle = (): Promise<void> => new Promise((done) => setTimeout(done, 0));

describe('passkey sign in focus after a cancelled prompt', () => {
    beforeEach(() => {
        vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, json: async () => ({ options: {} }) })));
        vi.stubGlobal('PasskeyCore', { isAvailable: () => true, prepareRequestOptions: () => ({}) });
        Object.defineProperty(navigator, 'credentials', {
            configurable: true,
            value: { get: () => Promise.reject(cancelled()) },
        });
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        document.body.innerHTML = '';
    });

    /** Renders the storefront button, starts the script and returns the button. */
    function storefront(): HTMLButtonElement {
        document.body.innerHTML = '<input id="other"><div data-nebula-passkey-login>'
            + '<button data-passkey-submit></button><div data-passkey-error></div></div>';
        new Function(readFileSync(STOREFRONT, 'utf8'))();

        return document.querySelector('button')!;
    }

    /** Does what a browser does to a focused button that gets disabled; happy-dom keeps the focus. */
    function dropFocus(button: HTMLButtonElement): void {
        button.disabled = false;
        button.blur();
        button.disabled = true;
        expect(document.activeElement).toBe(document.body);
    }

    it('returns focus to the storefront button', async () => {
        const button = storefront();
        button.focus();
        button.click();
        dropFocus(button);
        await settle();

        expect(document.activeElement).toBe(button);
    });

    it('leaves focus where the visitor moved it on the storefront', async () => {
        const button = storefront();
        button.click();
        document.getElementById('other')!.focus();
        await settle();

        expect(document.activeElement).toBe(document.getElementById('other'));
    });

    it('returns focus to the admin login button', async () => {
        const script = readFileSync(ADMIN, 'utf8').split('<script>').pop()!
            .split('</script>')[0]!
            .replace(/<\?=.*?\?>/g, '0');
        const component = new Function(`${script}; return passkeyLogin();`)();
        const button = document.body.appendChild(document.createElement('button'));
        component.$refs = { button };
        component.$nextTick = (callback: () => void) => queueMicrotask(callback);

        await component.login();
        await settle();

        expect(document.activeElement).toBe(button);
    });
});
