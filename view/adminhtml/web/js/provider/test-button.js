/**
 * Test Connection button of the provider form.
 *
 * The button opens the test in a popup, where the admin logs in at the identity provider. The result page of the popup
 * sends the result back through a BroadcastChannel and through window.opener. Two paths are necessary, because an IdP
 * that sets Cross-Origin-Opener-Policy disconnects the popup from its opener. The form acknowledges the result, and
 * shows it.
 */
define([
    'jquery',
    'Visus_AdminSsoLogin/js/provider/test-result-renderer',
    'Magento_Ui/js/modal/alert',
    'Magento_Ui/js/modal/modal',
    'mage/translate'
], function ($, renderResult, alert, modal, $t) {
    'use strict';

    var CHANNEL = 'visus_sso_test',
        RESULT = 'visus_sso_test_result',
        ACK = 'visus_sso_test_ack';

    return function (config, element) {
        var providerId = config.providerId,
            channel = typeof window.BroadcastChannel === 'function' ? new window.BroadcastChannel(CHANNEL) : null,
            shown = {},
            waiting = false,
            show,
            receive;

        /**
         * Show a result in a modal.
         *
         * @param {Object} result
         */
        show = function (result) {
            var $content = $('<div class="visus-sso-test-modal"></div>').html(renderResult(result));

            modal({
                title: $t('Identity Provider Test'),
                type: 'slide',
                buttons: [{
                    text: $t('Close'),
                    class: 'action-primary',
                    click: function () {
                        this.closeModal();
                    }
                }],
                closed: function () {
                    $content.remove();
                }
            }, $content);
            $content.modal('openModal');
        };

        /**
         * Take a message of the popup.
         *
         * @param {Object} data
         * @param {Window|null} source
         */
        receive = function (data, source) {
            var result = data && data.result;

            if (!waiting || !data || data.type !== RESULT || !result
                || result['provider_id'] !== null && result['provider_id'] !== undefined
                    && result['provider_id'] !== providerId
            ) {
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
            show(result);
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

        $(element).on('click', function (event) {
            var popup;

            event.preventDefault();
            popup = window.open(config.url, CHANNEL, 'popup,width=720,height=800');
            if (!popup) {
                alert({
                    content: $t('The browser blocked the popup of the test. Allow popups for this site, and try again.')
                });

                return;
            }
            waiting = true;
            popup.focus();
        });
    };
});
