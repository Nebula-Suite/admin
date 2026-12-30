/**
 * Offers to add a passkey on this device, once, after a sign-in with a passkey from another one.
 *
 * `PasskeyCore.rememberSignIn` leaves a note on the login page; this script reads it on the page
 * behind the login. Plain script with its settings on data attributes, so it runs under a Content
 * Security Policy without inline script.
 */
(function () {
    'use strict';

    var NOTE_LIFETIME = 10 * 60 * 1000;

    /**
     * Reads and removes the note left by the login page.
     *
     * @param {string} scope
     * @returns {boolean} true when the last passkey sign-in used another device
     */
    function takeNote(scope) {
        try {
            var key = 'nebula-passkey-other-device-' + scope;
            var time = Number(sessionStorage.getItem(key));
            sessionStorage.removeItem(key);
            return time > 0 && Date.now() - time < NOTE_LIFETIME;
        } catch (e) {
            return false;
        }
    }

    /**
     * Reads whether the offer was answered before.
     *
     * @param {string} key
     * @returns {boolean} true when this account already answered here, or when an answer cannot be kept
     */
    function isAnswered(key) {
        try {
            return localStorage.getItem(key) !== null;
        } catch (e) {
            return true;
        }
    }

    /**
     * Remembers that the offer was answered.
     *
     * @param {string} key
     * @returns {void}
     */
    function saveAnswer(key) {
        try {
            localStorage.setItem(key, '1');
        } catch (e) {
            // Without storage the offer still closes.
        }
    }

    /**
     * Moves focus to the page content, because the button that had it is gone.
     *
     * @returns {void}
     */
    function focusContent() {
        var content = document.querySelector('main, [role="main"]');
        if (!content) {
            return;
        }
        if (!content.hasAttribute('tabindex')) {
            content.setAttribute('tabindex', '-1');
        }
        content.focus({preventScroll: true});
    }

    /**
     * Writes the offer into the empty live region: unhiding text that is already there is not read out.
     *
     * @param {HTMLElement} offer
     * @returns {void}
     */
    function announce(offer) {
        var status = document.querySelector('[data-passkey-offer-status]');
        status.textContent = offer.querySelector('p').textContent.trim();
    }

    /**
     * Shows the offer when the last sign-in asks for it and wires its two answers.
     *
     * @param {HTMLElement} offer
     * @returns {void}
     */
    function bind(offer) {
        if (offer.hasAttribute('data-passkey-bound')) {
            return;
        }
        offer.setAttribute('data-passkey-bound', '');

        var scope = offer.getAttribute('data-scope');
        var answerKey = 'nebula-passkey-offer-answered-' + scope + '-' + offer.getAttribute('data-account');

        if (!takeNote(scope) || isAnswered(answerKey)) {
            return;
        }

        var credential = window.PublicKeyCredential;
        if (!credential || !credential.isUserVerifyingPlatformAuthenticatorAvailable) {
            return;
        }

        credential.isUserVerifyingPlatformAuthenticatorAvailable().then(function (isAvailable) {
            offer.hidden = !isAvailable;
            if (isAvailable) {
                announce(offer);
            }
        }).catch(function () {});

        offer.querySelector('[data-passkey-offer-accept]').addEventListener('click', function () {
            saveAnswer(answerKey);
        });
        offer.querySelector('[data-passkey-offer-decline]').addEventListener('click', function () {
            saveAnswer(answerKey);
            offer.hidden = true;
            focusContent();
        });
    }

    /**
     * Binds every offer on the page.
     *
     * @returns {void}
     */
    function start() {
        document.querySelectorAll('[data-nebula-passkey-offer]').forEach(bind);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
