/**
 * "My Passkeys" in the customer account.
 *
 * Plain script, no framework, configuration on data attributes. The list is rendered server side;
 * this file only mutates it in response to what the endpoints report, so the page is complete and
 * readable before any of this runs.
 *
 * Every row is built with `textContent` rather than `innerHTML`. The label is customer supplied,
 * and although it is stripped and capped server side, a rendering path that cannot interpret markup
 * at all is a stronger guarantee than one that relies on the input having been cleaned earlier.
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

    ready(function () {
        var root = document.querySelector('[data-nebula-passkey-account]');
        if (!root) {
            return;
        }

        var config = {
            formKey: root.getAttribute('data-form-key'),
            registrationOptionsUrl: root.getAttribute('data-registration-options-url'),
            registrationVerifyUrl: root.getAttribute('data-registration-verify-url'),
            deleteUrl: root.getAttribute('data-delete-url'),
            renameUrl: root.getAttribute('data-rename-url'),
            genericError: root.getAttribute('data-generic-error'),
            namePrompt: root.getAttribute('data-name-prompt'),
            confirmDelete: root.getAttribute('data-confirm-delete'),
            never: root.getAttribute('data-never-label'),
            renameLabel: root.getAttribute('data-rename-label'),
            deleteLabel: root.getAttribute('data-delete-label'),
            saveLabel: root.getAttribute('data-save-label'),
            cancelLabel: root.getAttribute('data-cancel-label')
        };

        var addButton = root.querySelector('[data-passkey-add]');
        var errorBox = root.querySelector('[data-passkey-error]');
        var tableBody = root.querySelector('[data-passkey-rows]');
        var emptyState = root.querySelector('[data-passkey-empty]');
        var tableWrap = root.querySelector('[data-passkey-table]');
        var unsupported = root.querySelector('[data-passkey-unsupported]');

        if (!window.PasskeyCore || !window.PasskeyCore.isAvailable()) {
            // The list still renders: a customer who enrolled on a phone must be able to see and
            // remove those credentials from a desktop browser that cannot create new ones.
            if (addButton) {
                addButton.classList.add('nebula-passkey-hidden');
            }
            if (unsupported) {
                unsupported.classList.remove('nebula-passkey-hidden');
            }
        }

        function showError(message) {
            if (!errorBox) {
                return;
            }
            errorBox.textContent = message;
            errorBox.classList.remove('nebula-passkey-hidden');
        }

        function clearError() {
            if (errorBox) {
                errorBox.classList.add('nebula-passkey-hidden');
            }
        }

        function refreshEmptyState() {
            var hasRows = tableBody && tableBody.children.length > 0;
            if (emptyState) {
                emptyState.classList.toggle('nebula-passkey-hidden', hasRows);
            }
            if (tableWrap) {
                tableWrap.classList.toggle('nebula-passkey-hidden', !hasRows);
            }
        }

        function formatDate(value) {
            if (!value) {
                return config.never;
            }
            var parsed = new Date(value.replace(' ', 'T') + 'Z');
            return isNaN(parsed.getTime())
                ? value
                : parsed.toLocaleDateString(undefined, {year: 'numeric', month: 'short', day: 'numeric'});
        }

        function textButton(label, className, onClick) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'nebula-passkey-account__action ' + (className || '');
            button.textContent = label;
            button.addEventListener('click', onClick);
            return button;
        }

        function buildRow(credential) {
            var row = document.createElement('tr');
            row.setAttribute('data-passkey-row', String(credential.entityId));

            var nameCell = document.createElement('td');
            var nameText = document.createElement('span');
            nameText.textContent = credential.friendlyName;
            nameCell.appendChild(nameText);

            var createdCell = document.createElement('td');
            createdCell.className = 'nebula-passkey-account__meta';
            createdCell.textContent = formatDate(credential.createdAt);

            var usedCell = document.createElement('td');
            usedCell.className = 'nebula-passkey-account__meta';
            usedCell.textContent = formatDate(credential.lastUsedAt);

            var actionCell = document.createElement('td');
            var actions = document.createElement('div');
            actions.className = 'nebula-passkey-account__row-actions';

            actions.appendChild(textButton(config.renameLabel, '', function () {
                startRename(row, nameCell, nameText, credential);
            }));
            actions.appendChild(textButton(config.deleteLabel, '', function () {
                removeCredential(row, credential);
            }));

            actionCell.appendChild(actions);
            row.appendChild(nameCell);
            row.appendChild(createdCell);
            row.appendChild(usedCell);
            row.appendChild(actionCell);

            return row;
        }

        function startRename(row, nameCell, nameText, credential) {
            if (nameCell.querySelector('input')) {
                return;
            }

            var input = document.createElement('input');
            input.type = 'text';
            input.className = 'nebula-passkey-account__rename-input';
            input.value = credential.friendlyName;
            input.maxLength = 60;

            var controls = document.createElement('div');
            controls.className = 'nebula-passkey-account__row-actions';

            function finish() {
                nameCell.textContent = '';
                nameText.textContent = credential.friendlyName;
                nameCell.appendChild(nameText);
            }

            controls.appendChild(textButton(config.saveLabel, '', function () {
                var name = input.value.trim();
                if (!name) {
                    return;
                }
                post(config.renameUrl, {
                    entity_id: credential.entityId,
                    friendly_name: name,
                    form_key: config.formKey
                }).then(function (result) {
                    if (!result.ok) {
                        throw new Error(result.data.error || config.genericError);
                    }
                    credential.friendlyName = result.data.friendlyName;
                    clearError();
                    finish();
                }).catch(function (err) {
                    showError((err && err.message) || config.genericError);
                });
            }));
            controls.appendChild(textButton(config.cancelLabel, '', finish));

            nameCell.textContent = '';
            nameCell.appendChild(input);
            nameCell.appendChild(controls);
            input.focus();
        }

        function removeCredential(row, credential) {
            if (!window.confirm(config.confirmDelete.replace('%1', credential.friendlyName))) {
                return;
            }

            post(config.deleteUrl, {
                entity_id: credential.entityId,
                form_key: config.formKey
            }).then(function (result) {
                if (!result.ok) {
                    throw new Error(result.data.error || config.genericError);
                }
                row.remove();
                clearError();
                refreshEmptyState();
            }).catch(function (err) {
                showError((err && err.message) || config.genericError);
            });
        }

        if (addButton) {
            addButton.addEventListener('click', function () {
                clearError();
                addButton.disabled = true;

                post(config.registrationOptionsUrl, {form_key: config.formKey}).then(function (result) {
                    if (!result.ok) {
                        throw new Error(result.data.error || config.genericError);
                    }

                    // Asked BEFORE the browser prompt. Asking afterwards leaves a registered
                    // authenticator with no name if the customer dismisses the box, and there is no
                    // way back to it: the ceremony is finished and the challenge is spent.
                    var name = window.prompt(config.namePrompt) || '';
                    var options = window.PasskeyCore.prepareCreationOptions(result.data.options);

                    return navigator.credentials.create({publicKey: options}).then(function (attestation) {
                        return post(config.registrationVerifyUrl, {
                            challengeToken: result.data.challengeToken,
                            attestationResponse: window.PasskeyCore.serializeAttestationResponse(attestation),
                            friendlyName: name.trim(),
                            form_key: config.formKey
                        });
                    });
                }).then(function (result) {
                    if (!result.ok || !result.data.success) {
                        throw new Error(result.data.error || config.genericError);
                    }
                    tableBody.appendChild(buildRow(result.data.credential));
                    refreshEmptyState();
                }).catch(function (err) {
                    if (!err || err.name !== 'NotAllowedError') {
                        showError((err && err.message) || config.genericError);
                    }
                }).finally(function () {
                    addButton.disabled = false;
                });
            });
        }

        // Server-rendered rows get their behaviour attached here, so the markup and the rows this
        // script appends are built by the same code path rather than two that can drift.
        var initial = JSON.parse(root.getAttribute('data-credentials') || '[]');
        initial.forEach(function (credential) {
            tableBody.appendChild(buildRow(credential));
        });
        refreshEmptyState();
    });
})();
