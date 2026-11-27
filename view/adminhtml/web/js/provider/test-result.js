/**
 * Result page of a test of an identity provider, in the popup of the provider form.
 *
 * The page sends the result to the provider form, and closes when the form acknowledges it. Without an
 * acknowledgement, for example when the user closed the form, the page shows the result itself.
 */
define([
    'jquery',
    'Visus_AdminSsoLogin/js/provider/test-result-renderer'
], function ($, renderResult) {
    'use strict';

    var CHANNEL = 'visus_sso_test',
        RESULT = 'visus_sso_test_result',
        ACK = 'visus_sso_test_ack',
        TIMEOUT = 1500;

    return function (config, element) {
        var id = String(Date.now()) + Math.random().toString(16).slice(2),
            message = {type: RESULT, id: id, result: config.result},
            channel = typeof window.BroadcastChannel === 'function' ? new window.BroadcastChannel(CHANNEL) : null,
            done = false,
            timer,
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
            clearTimeout(timer);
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

        timer = setTimeout(function () {
            if (!done) {
                done = true;
                $(element).html(renderResult(config.result));
            }
        }, TIMEOUT);
    };
});
