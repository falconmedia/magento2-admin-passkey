/**
 * Copyright (c) FalconMedia. All rights reserved.
 * See LICENSE for license details.
 *
 * "Confirm with passkey" for Admin forms that ask for "Your Password".
 *
 * The current-password field is hidden and no longer required in the browser.
 * When a save action is clicked while the field is empty, the admin confirms with
 * a user-verified passkey; the server returns a single-use token that is put in
 * the field, after which the original click is replayed. The server still refuses
 * the save without a valid token or the correct password. The admin can always
 * switch back to typing the password.
 */
define(['jquery'], function ($) {
    'use strict';

    function base64UrlToBytes(value) {
        var padded = value.replace(/-/g, '+').replace(/_/g, '/'),
            pad = padded.length % 4,
            binary,
            bytes,
            i;

        if (pad) {
            padded += new Array(5 - pad).join('=');
        }
        binary = window.atob(padded);
        bytes = new Uint8Array(binary.length);
        for (i = 0; i < binary.length; i++) {
            bytes[i] = binary.charCodeAt(i);
        }

        return bytes;
    }

    function bufferToBase64Url(buffer) {
        var bytes = new Uint8Array(buffer),
            binary = '',
            i;

        for (i = 0; i < bytes.length; i++) {
            binary += String.fromCharCode(bytes[i]);
        }

        return window.btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    function toRequestOptions(publicKey) {
        var options = $.extend({}, publicKey);

        options.challenge = base64UrlToBytes(publicKey.challenge);
        if (Array.isArray(publicKey.allowCredentials)) {
            options.allowCredentials = publicKey.allowCredentials.map(function (descriptor) {
                return $.extend({}, descriptor, {id: base64UrlToBytes(descriptor.id)});
            });
        }

        return options;
    }

    function serializeAssertion(credential) {
        var response = credential.response;

        return JSON.stringify({
            id: credential.id,
            type: credential.type,
            rawId: bufferToBase64Url(credential.rawId),
            response: {
                authenticatorData: bufferToBase64Url(response.authenticatorData),
                clientDataJSON: bufferToBase64Url(response.clientDataJSON),
                signature: bufferToBase64Url(response.signature),
                userHandle: response.userHandle ? bufferToBase64Url(response.userHandle) : null
            }
        });
    }

    return function (config) {
        var $fields = $(config.fieldSelector),
            supported = !!(window.PublicKeyCredential && navigator.credentials),
            busy = false,
            replaying = false;

        if (!$fields.length) {
            return;
        }

        function post(url, data) {
            return $.ajax({
                url: url,
                type: 'POST',
                dataType: 'json',
                data: $.extend({form_key: window.FORM_KEY}, data || {})
            });
        }

        function fieldRow($field) {
            return $field.closest('.admin__field, .field');
        }

        function usePassword($field, message) {
            var $row = fieldRow($field);

            $field.data('apkMode', 'password');
            $field.val('');
            // Back to a normal password input (see usePasskey()).
            $field.attr('type', 'password').removeAttr('autocomplete');
            $field.addClass('required-entry validate-current-password').attr('required', 'required');
            $row.show();
            $row.siblings('.apk-stepup-note').remove();
            if (message) {
                $('<div class="message message-warning apk-stepup-note"></div>').text(message).insertBefore($row);
            }
            $field.trigger('focus');
        }

        function usePasskey($field) {
            var $row = fieldRow($field),
                $note = $('<div class="admin__field apk-stepup-note"><div class="admin__field-control"></div></div>'),
                $link = $('<a href="#"></a>').text(config.labels.usePassword);

            $field.data('apkMode', 'passkey');
            $field.removeClass('required-entry validate-current-password').removeAttr('required');
            // The field will carry a one-time token, not a password: a hidden input with
            // autocomplete off keeps password managers from offering to save or fill it.
            $field.attr({type: 'hidden', autocomplete: 'off'});
            $row.hide();
            $note.find('.admin__field-control')
                .append($('<span></span>').text(config.labels.hint + ' '))
                .append($link);
            $link.on('click', function (event) {
                event.preventDefault();
                usePassword($field);
            });
            $note.insertBefore($row);
        }

        var prefetched = null,
            PREFETCH_MAX_AGE_MS = 4 * 60 * 1000;

        // Fetch options ahead of the click: Safari only shows the passkey prompt
        // while the click's user activation is still fresh.
        function prefetchOptions() {
            prefetched = null;
            post(config.optionsUrl).done(function (response) {
                if (response && response.success && response.publicKey) {
                    prefetched = {publicKey: response.publicKey, at: Date.now()};
                }
            });
        }

        function takeOptions() {
            var options = prefetched;

            prefetched = null;
            if (options && Date.now() - options.at < PREFETCH_MAX_AGE_MS) {
                return $.Deferred().resolve({success: true, publicKey: options.publicKey}).promise();
            }

            return post(config.optionsUrl);
        }

        function confirmWithPasskey() {
            return takeOptions().then(function (response) {
                if (!response || !response.success || !response.publicKey) {
                    return $.Deferred().reject().promise();
                }

                return navigator.credentials.get({publicKey: toRequestOptions(response.publicKey)});
            }).then(function (credential) {
                if (!credential) {
                    return $.Deferred().reject().promise();
                }

                return post(config.verifyUrl, {assertion: serializeAssertion(credential)});
            }).then(function (response) {
                if (!response || !response.success || !response.token) {
                    return $.Deferred().reject().promise();
                }

                return response.token;
            });
        }

        if (!supported) {
            $fields.each(function () {
                $(this).data('apkMode', 'password');
            });

            return;
        }

        $fields.each(function () {
            usePasskey($(this));
        });

        /**
         * Actions that need the current password: Save (incl. split-button
         * options such as "Save & Activate") on every such form, and Delete
         * only on the user edit page. Dropdown toggles are never intercepted.
         */
        function needsConfirmation(target) {
            var trigger = target.closest('.page-actions button, .page-actions .item, .page-main-actions button');

            if (!trigger || $(trigger).is('.action-toggle')) {
                return null;
            }
            if (trigger.id === 'delete') {
                return $('body').is('.adminhtml-user-edit') ? trigger : null;
            }

            // "Save Role" gets a random id, so it is matched on its save class.
            return /^(save|activate)/.test(trigger.id || '') || $(trigger).hasClass('save') ? trigger : null;
        }

        // Capture phase: runs before Magento's own save handlers on the button.
        document.addEventListener('click', function (event) {
            var button = replaying ? null : needsConfirmation(event.target),
                $pending;

            if (!button) {
                return;
            }

            $pending = $fields.filter(function () {
                return $(this).data('apkMode') === 'passkey' && $(this).val() === '';
            });
            if (!$pending.length) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();
            if (busy) {
                return;
            }
            busy = true;

            $.when(confirmWithPasskey()).done(function (token) {
                $pending.val(token);
                replaying = true;
                try {
                    button.click();
                } finally {
                    replaying = false;
                }
            }).fail(function () {
                $pending.each(function () {
                    usePassword($(this), config.labels.failed);
                });
            }).always(function () {
                busy = false;
            });
        }, true);

        // Prefetch now and refresh before the challenge expires.
        prefetchOptions();
        window.setInterval(function () {
            if ($fields.filter(function () {
                return $(this).data('apkMode') === 'passkey';
            }).length) {
                prefetchOptions();
            }
        }, PREFETCH_MAX_AGE_MS);
    };
});
