/**
 * Identity verification button of the admin forms, for an admin user that single sign-on manages.
 *
 * The button opens the re-authentication in a popup, where the user signs in again at their identity provider. The
 * completion page of the popup sends the result back through a BroadcastChannel and through window.opener. Two paths
 * are necessary, because an IdP that sets Cross-Origin-Opener-Policy disconnects the popup from its opener. The button
 * acknowledges the result, and shows it. The admin session holds the proof of the verification, so the form posts
 * nothing for it.
 */
define([
    'jquery',
    'Magento_Ui/js/modal/alert',
    'mage/translate'
], function ($, alert, $t) {
    'use strict';

    var CHANNEL = 'visus_sso_reauth',
        RESULT = 'visus_sso_reauth_result',
        ACK = 'visus_sso_reauth_ack';

    return function (config, element) {
        var $button = $(element),
            channel = typeof window.BroadcastChannel === 'function' ? new window.BroadcastChannel(CHANNEL) : null,
            shown = {},
            waiting = false,
            receive;

        /**
         * Take a message of the popup.
         *
         * @param {Object} data
         * @param {Window|null} source
         */
        receive = function (data, source) {
            var result = data && data.result;

            if (!waiting || !data || data.type !== RESULT || !result) {
                return;
            }

            if (channel) {
                channel.postMessage({type: ACK, id: data.id});
            }

            if (source && typeof source.postMessage === 'function') {
                source.postMessage({type: ACK, id: data.id}, window.location.origin);
            }

            if (shown[data.id]) {
                return;
            }

            shown[data.id] = true;
            waiting = false;

            if (result.verified) {
                $button.text($t('Identity Verified')).prop('disabled', true).addClass('disabled');
            } else {
                alert({
                    content: $('<div>').text(result.message || $t('The module cannot verify your identity.')).html()
                });
            }
        };

        if (channel) {
            channel.onmessage = function (event) {
                receive(event.data, null);
            };
        }

        window.addEventListener('message', function (event) {
            if (event.origin === window.location.origin) {
                receive(event.data, event.source);
            }
        });

        $button.on('click', function (event) {
            var popup;

            event.preventDefault();
            popup = window.open(config.url, CHANNEL, 'popup,width=720,height=800');

            if (!popup) {
                alert({
                    content: $t('The browser blocked the popup. Allow popups for this site, and try again.')
                });

                return;
            }

            waiting = true;
            popup.focus();
        });
    };
});
