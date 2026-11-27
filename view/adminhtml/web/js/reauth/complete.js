/**
 * Completion page of a re-authentication, in the popup of the identity verification button.
 *
 * The page sends the result to the form, and closes when the form acknowledges it. Without an acknowledgement, for
 * example when the user closed the form, the page continues to show the message of the result.
 */
define([], function () {
    'use strict';

    var CHANNEL = 'visus_sso_reauth',
        RESULT = 'visus_sso_reauth_result',
        ACK = 'visus_sso_reauth_ack';

    return function (config) {
        var id = String(Date.now()) + Math.random().toString(16).slice(2),
            message = {type: RESULT, id: id, result: config.result},
            channel = typeof window.BroadcastChannel === 'function' ? new window.BroadcastChannel(CHANNEL) : null,
            done = false,
            acknowledge;

        /**
         * Close the popup when the form has the result.
         *
         * @param {Object} data
         */
        acknowledge = function (data) {
            if (done || !data || data.type !== ACK || data.id !== id) {
                return;
            }

            done = true;
            window.close();
        };

        if (channel) {
            channel.onmessage = function (event) {
                acknowledge(event.data);
            };
            channel.postMessage(message);
        }

        window.addEventListener('message', function (event) {
            if (event.origin === window.location.origin) {
                acknowledge(event.data);
            }
        });

        if (window.opener && window.opener !== window) {
            try {
                window.opener.postMessage(message, window.location.origin);
            } catch (e) {
                // The opener is closed or on a different origin. The channel or the page shows the result.
            }
        }
    };
});
