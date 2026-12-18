/**
 * Customer login form behaviour: Show Password and the submit lock.
 *
 * Plain script, no RequireJS and no inline code, so it also works under a strict Content Security
 * Policy. Required and email validation is the browser's own constraint validation.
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

    ready(function () {
        /** @type {HTMLFormElement|null} */
        var form = document.getElementById('login-form');

        if (!form) {
            return;
        }

        /** @type {HTMLInputElement|null} */
        var password = form.querySelector('#password');
        /** @type {HTMLInputElement|null} */
        var toggle = form.querySelector('[data-role="show-password"]');

        if (password && toggle) {
            toggle.addEventListener('change', function () {
                password.type = toggle.checked ? 'text' : 'password';
            });
        }

        form.addEventListener('submit', function () {
            var send = form.querySelector('button[type="submit"]');

            if (send) {
                // Disabled after the event so the button's own value still posts.
                window.setTimeout(function () {
                    send.disabled = true;
                }, 0);
            }
        });
    });
}());
