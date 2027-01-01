/**
 * Nebula Passkey Core — standalone WebAuthn browser utilities.
 * No AMD, no RequireJS, no jQuery. Plain IIFE exposed as window.PasskeyCore.
 */
(function () {
    'use strict';

    var PasskeyCore = {
        isAvailable: function () {
            return !!(window.PublicKeyCredential &&
                typeof window.PublicKeyCredential === 'function' &&
                typeof navigator.credentials !== 'undefined' &&
                typeof navigator.credentials.get === 'function');
        },

        /**
         * Notes for passkey-offer.js whether a sign-in used a passkey from another device.
         *
         * @param {PublicKeyCredential} credential
         * @param {string} scope 'admin' or 'customer', which share one origin
         * @returns {void}
         */
        rememberSignIn: function (credential, scope) {
            try {
                var key = 'nebula-passkey-other-device-' + scope;
                if (credential.authenticatorAttachment === 'cross-platform') {
                    sessionStorage.setItem(key, String(Date.now()));
                } else {
                    sessionStorage.removeItem(key);
                }
            } catch (e) {
                // Without storage there is no offer. The sign-in goes on.
            }
        },

        base64urlToBuffer: function (base64url) {
            var base64 = base64url.replace(/-/g, '+').replace(/_/g, '/');
            var padded = base64.padEnd(base64.length + (4 - (base64.length % 4)) % 4, '=');
            var binary = atob(padded);
            var buffer = new Uint8Array(binary.length);
            for (var i = 0; i < binary.length; i++) {
                buffer[i] = binary.charCodeAt(i);
            }
            return buffer.buffer;
        },

        bufferToBase64url: function (buffer) {
            var bytes = new Uint8Array(buffer);
            var binary = '';
            for (var i = 0; i < bytes.byteLength; i++) {
                binary += String.fromCharCode(bytes[i]);
            }
            return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=/g, '');
        },

        prepareRequestOptions: function (options) {
            var prepared = Object.assign({}, options);
            if (prepared.challenge) {
                prepared.challenge = this.base64urlToBuffer(prepared.challenge);
            }
            if (Array.isArray(prepared.allowCredentials)) {
                prepared.allowCredentials = prepared.allowCredentials.map(function (cred) {
                    return Object.assign({}, cred, {
                        id: PasskeyCore.base64urlToBuffer(cred.id)
                    });
                });
            }
            return prepared;
        },

        prepareCreationOptions: function (options) {
            var prepared = Object.assign({}, options);
            if (prepared.challenge) {
                prepared.challenge = this.base64urlToBuffer(prepared.challenge);
            }
            if (prepared.user && prepared.user.id) {
                prepared.user = Object.assign({}, prepared.user, {
                    id: this.base64urlToBuffer(prepared.user.id)
                });
            }
            if (Array.isArray(prepared.excludeCredentials)) {
                prepared.excludeCredentials = prepared.excludeCredentials.map(function (cred) {
                    return Object.assign({}, cred, {
                        id: PasskeyCore.base64urlToBuffer(cred.id)
                    });
                });
            }
            return prepared;
        },

        /**
         * Flatten an assertion into the JSON the server's denormalizer expects.
         *
         * Returns a STRING, already encoded. Callers put it straight into a form field; encoding
         * it again produces a JSON document whose payload is a quoted string, which the webauthn
         * library denormalizes as a string and rejects with a TypeError about array_key_exists.
         *
         * @param {PublicKeyCredential} assertion
         * @returns {string} JSON
         */
        serializeAssertionResponse: function (assertion) {
            var response = assertion.response;
            return JSON.stringify({
                id: assertion.id,
                rawId: this.bufferToBase64url(assertion.rawId),
                type: assertion.type,
                response: {
                    authenticatorData: this.bufferToBase64url(response.authenticatorData),
                    clientDataJSON: this.bufferToBase64url(response.clientDataJSON),
                    signature: this.bufferToBase64url(response.signature),
                    userHandle: response.userHandle
                        ? this.bufferToBase64url(response.userHandle)
                        : null
                },
                clientExtensionResults: assertion.getClientExtensionResults
                    ? assertion.getClientExtensionResults()
                    : {}
            });
        },

        /**
         * Flatten an attestation into the JSON the server's denormalizer expects.
         * Returns a STRING, already encoded. See serializeAssertionResponse above.
         *
         * @param {PublicKeyCredential} attestation
         * @returns {string} JSON
         */
        serializeAttestationResponse: function (attestation) {
            var response = attestation.response;
            return JSON.stringify({
                id: attestation.id,
                rawId: this.bufferToBase64url(attestation.rawId),
                type: attestation.type,
                response: {
                    attestationObject: this.bufferToBase64url(response.attestationObject),
                    clientDataJSON: this.bufferToBase64url(response.clientDataJSON)
                },
                clientExtensionResults: attestation.getClientExtensionResults
                    ? attestation.getClientExtensionResults()
                    : {}
            });
        }
    };

    window.PasskeyCore = PasskeyCore;
})();
