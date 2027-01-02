/**
 * Storefront passkey sign-in.
 *
 * Plain script, no RequireJS and no inline code. Configuration arrives on data attributes of the
 * root element rather than in a `<script>` block, so this file works under a Content Security
 * Policy that forbids inline script, which the storefront is much likelier than the admin to be
 * running in enforce mode.
 *
 * Progressive enhancement, deliberately. The markup ships hidden and this reveals it only once the
 * browser has proved it can do WebAuthn, so a browser without it, or a page served over plain HTTP
 * where the API is unavailable, shows the ordinary password form and nothing that fails when
 * pressed.
 */
(function () {
    'use strict';

    function ready(fn) {
        if (document.readyState !== 'loading') {
            fn();
        } else {
            document.addEventListener('DOMContentLoaded', fn);
        }
    }

    function post(url, params) {
        return fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: new URLSearchParams(params)
        }).then(function (response) {
            return response.json().then(function (data) {
                return {ok: response.ok, data: data};
            });
        });
    }

    /**
     * Wires one passkey sign-in root. A page can hold several (the login form and a header
     * account drawer), and the script can load once per block, so a root binds only once.
     *
     * @param {HTMLElement} root
     */
    function bind(root) {
        if (root.hasAttribute('data-passkey-bound')) {
            return;
        }
        root.setAttribute('data-passkey-bound', '');

        var optionsUrl = root.getAttribute('data-options-url');
        var verifyUrl = root.getAttribute('data-verify-url');
        var button = root.querySelector('[data-passkey-submit]');
        var error = root.querySelector('[data-passkey-error]');
        var busyLabel = root.getAttribute('data-busy-label');

        // Write the busy/idle text to the LABEL, never to the button.
        //
        // Assigning `textContent` replaces every child of the element, so writing to the button
        // deleted the icon beside the label the first time a sign-in failed — and it stayed gone
        // until the page was reloaded. The templates mark their label span with
        // `data-passkey-label` for this reason.
        //
        // The fallback keeps a template that predates the attribute working exactly as it did,
        // icon loss included: silently doing nothing would be worse, because a button that never
        // says "Verifying..." looks like a button that did not register the click.
        var label = root.querySelector('[data-passkey-label]') || button;
        var idleLabel = label ? label.textContent : '';

        root.classList.remove('nebula-passkey-hidden');

        function fail(message) {
            if (error) {
                error.textContent = message;
                error.classList.remove('nebula-passkey-hidden');
            }
            if (button) {
                button.disabled = false;
                // Disabling the button while busy dropped its focus to the page.
                if (document.activeElement === document.body || document.activeElement === button) {
                    button.focus();
                }
            }
            if (label) {
                label.textContent = idleLabel;
            }
        }

        button.addEventListener('click', function () {
            if (error) {
                error.classList.add('nebula-passkey-hidden');
            }
            button.disabled = true;
            if (label) {
                label.textContent = busyLabel;
            }

            // The email is a hint that narrows allowCredentials, not a requirement. Left empty,
            // the authenticator offers whatever discoverable credential it holds for this origin,
            // which is the flow most people expect from a passkey.
            //
            // Scoped to the form this button sits in, and addressed by field name. Luma renders an
            // authentication popup on every page whose fields carry the same ids as the login
            // form's, so getElementById would read whichever came first in the DOM: usually the
            // hidden popup, always empty.
            var form = root.closest('form');
            var emailField = form
                ? form.querySelector('[name="login[username]"]')
                : document.querySelector('.form-login [name="login[username]"]');
            var email = emailField ? emailField.value.trim() : '';

            var credential = null;

            post(optionsUrl, {email: email}).then(function (result) {
                if (!result.ok) {
                    throw new Error(result.data.error || root.getAttribute('data-generic-error'));
                }

                var options = window.PasskeyCore.prepareRequestOptions(result.data.options);

                return navigator.credentials.get({publicKey: options}).then(function (assertion) {
                    credential = assertion;
                    return post(verifyUrl, {
                        challengeToken: result.data.challengeToken,
                        assertionResponse: window.PasskeyCore.serializeAssertionResponse(assertion)
                    });
                });
            }).then(function (result) {
                if (!result.ok || !result.data.success) {
                    throw new Error(result.data.error || root.getAttribute('data-generic-error'));
                }
                window.PasskeyCore.rememberSignIn(credential, 'customer');
                window.location.href = result.data.redirectUrl;
            }).catch(function (err) {
                if (err && err.name === 'NotAllowedError') {
                    fail(root.getAttribute('data-cancelled-message'));
                    return;
                }
                fail((err && err.message) || root.getAttribute('data-generic-error'));
            });
        });
    }

    ready(function () {
        if (!window.PasskeyCore || !window.PasskeyCore.isAvailable()) {
            return;
        }

        document.querySelectorAll('[data-nebula-passkey-login]').forEach(bind);
    });
})();
