/**
 * Buttons of the API Tokens page of an admin user that single sign-on manages.
 *
 * Create asks the user to verify their identity with their identity provider, then requests a token and shows it one
 * time. Revoke All posts after a confirmation. It only removes access, so it asks for no identity check.
 */
define([
    'jquery',
    'mage/translate',
    'mageUtils',
    'Magento_Ui/js/modal/alert',
    'Magento_Ui/js/modal/confirm',
    'Visus_AdminSsoLogin/js/identity-check'
], function ($, $t, utils, alert, confirm, identityCheck) {
    'use strict';

    /**
     * Show a message, as text.
     *
     * @param {String} message
     */
    function showError(message) {
        alert({content: $('<div>').text(message).html()});
    }

    /**
     * Copy text to the clipboard. The Clipboard API needs a secure context. Without it, this function selects the text
     * of the field.
     *
     * @param {jQuery} $field
     * @returns {jQuery.Promise}
     */
    function copy($field) {
        var deferred = $.Deferred(),
            text = String($field.val());

        if (window.navigator.clipboard && window.isSecureContext) {
            window.navigator.clipboard.writeText(text).then(deferred.resolve, deferred.reject);

            return deferred.promise();
        }

        $field.trigger('focus').trigger('select');

        try {
            return document.execCommand('copy') ? deferred.resolve().promise() : deferred.reject().promise();
        } catch (e) {
            return deferred.reject().promise();
        }
    }

    /**
     * Put the Copy button back to its first state.
     *
     * @param {jQuery} $button
     * @param {jQuery} $label
     */
    function resetCopyButton($button, $label) {
        $label.text($t('Copy'));
        $button.removeClass('copied');
    }

    // The dialog content is HTML, so the Copy button works through a handler on the document.
    $(document).on('click', '[data-role="visus-sso-copy-token"]', function () {
        var $button = $(this),
            $dialog = $button.closest('.visus-sso-api-token-result'),
            $label = $button.find('span');

        copy($dialog.find('textarea')).done(function () {
            $label.text($t('Copied'));
            $button.addClass('copied');
            window.setTimeout(resetCopyButton.bind(null, $button, $label), 2000);
        }).fail(function () {
            $dialog.find('textarea').trigger('focus').trigger('select');
            $dialog.find('[data-role="copy-status"]').text($t('Press Ctrl+C or Cmd+C to copy the selected token.'));
        });
    });

    /**
     * Show the new token one time. When the user closes the dialog, the page reloads the list of tokens.
     *
     * @param {Object} response
     */
    function showToken(response) {
        var $content = $('<div>').append(
            $('<div class="visus-sso-api-token-result"></div>').append(
                $('<p class="visus-sso-api-token-warning"></p>')
                    .text($t('Copy the token now. You cannot see it again after you close this window.')),
                $('<textarea class="admin__control-textarea" rows="4" readonly spellcheck="false"></textarea>')
                    .attr('aria-label', $t('API token'))
                    .text(response.token),
                $('<div class="visus-sso-api-token-result-footer"></div>').append(
                    $('<span class="visus-sso-api-token-expires"></span>')
                        .text($t('Expires %1').replace('%1', response.expires_at)),
                    $('<button type="button" class="action-secondary" data-role="visus-sso-copy-token"></button>')
                        .append($('<span></span>').text($t('Copy')))
                ),
                $('<p class="visus-sso-api-token-copy-status" data-role="copy-status" aria-live="polite"></p>')
            )
        );

        alert({
            title: $t('Your API Token'),
            modalClass: 'visus-sso-api-token-modal',
            content: $content.html(),
            buttons: [{
                text: $t('Done'),
                class: 'action-primary action-accept',
                click: function () {
                    this.closeModal(true);
                }
            }],
            actions: {
                always: function () {
                    window.location.reload();
                }
            }
        });
    }

    return function (config, element) {
        var $element = $(element);

        $element.find('[data-role="create"]').on('click', function (event) {
            event.preventDefault();
            // The dialog itself tells a user that SSO manages how to verify their identity.
            identityCheck.ask({title: $t('Create API Token')}).done(function () {
                $.ajax({
                    url: config.createUrl,
                    type: 'POST',
                    dataType: 'json',
                    data: {'form_key': window.FORM_KEY},
                    showLoader: true
                }).done(function (response) {
                    if (response && response.token) {
                        showToken(response);
                    } else {
                        showError(response && response.error || $t('The module cannot create the token.'));
                    }
                }).fail(function () {
                    showError($t('The module cannot create the token.'));
                });
            });
        });

        $element.find('[data-role="revoke"]').on('click', function (event) {
            event.preventDefault();
            confirm({
                title: $t('Revoke All Tokens'),
                content: $t('All your admin API tokens stop working, also the tokens that you got another way.'),
                actions: {
                    confirm: function () {
                        utils.submit({url: config.revokeUrl, data: {}});
                    }
                }
            });
        });
    };
});
