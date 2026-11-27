/**
 * Asks the logged in admin user to verify their identity before a change of an identity provider, a domain or a service
 * provider key.
 *
 * A user with a password enters it. A user that single sign-on manages has no password. This user verifies their
 * identity again at their identity provider with the button of the dialog. The admin session holds the proof, so the
 * change posts no password. The page gives the settings of the user through x-magento-init.
 */
define([
    'jquery',
    'mage/translate',
    'Magento_Ui/js/modal/confirm',
    'Visus_AdminSsoLogin/js/reauth/verify-button'
], function ($, $t, confirm, verifyButton) {
    'use strict';

    var settings = {managed: false, reauthUrl: ''};

    /**
     * Take the settings of the logged in admin user.
     *
     * @param {Object} config
     */
    function identityCheck(config) {
        $.extend(settings, config);
    }

    /**
     * Ask for the identity of the admin user, in a confirmation.
     *
     * @param {Object} options The title and the message of the confirmation
     * @returns {jQuery.Promise} The promise resolves with the current password, which is empty for a user that SSO
     *     manages
     */
    identityCheck.ask = function (options) {
        var deferred = $.Deferred(),
            id = 'visus-sso-identity-check-' + Date.now(),
            $content = $('<div class="visus-sso-identity-check"></div>'),
            $password = $('<input type="password" class="admin__control-text" autocomplete="current-password">'),
            $button;

        if (options.message) {
            $content.append($('<p></p>').text(options.message));
        }

        if (settings.managed) {
            $button = $('<button type="button" class="action-secondary"></button>')
                .text($t('Verify with Your Identity Provider'));
            $content.append(
                $('<p></p>').text($t('Verify your identity with your identity provider, then confirm.')),
                $button
            );
            verifyButton({url: settings.reauthUrl}, $button[0]);
        } else {
            $content.append($('<div class="admin__field _required"></div>').append(
                $('<label class="admin__field-label"></label>').attr('for', id)
                    .append($('<span></span>').text($t('Your Password'))),
                $('<div class="admin__field-control"></div>').append($password.attr('id', id))
            ));
            $password.on('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    $content.closest('.modal-inner-wrap').find('.action-accept').trigger('click');
                }
            });
        }

        confirm({
            title: options.title,
            content: $content,
            buttons: [{
                text: $t('Cancel'),
                class: 'action-secondary action-dismiss',
                click: function (event) {
                    this.closeModal(event);
                }
            }, {
                text: $t('OK'),
                class: 'action-primary action-accept',
                click: function (event) {
                    if (!settings.managed && $password.val() === '') {
                        $password.trigger('focus');

                        return;
                    }
                    this.closeModal(event, true);
                }
            }],
            actions: {
                confirm: function () {
                    deferred.resolve(settings.managed ? '' : String($password.val()));
                },
                cancel: function () {
                    deferred.reject();
                }
            }
        });

        if (!settings.managed) {
            $password.trigger('focus');
        }

        return deferred.promise();
    };

    return identityCheck;
});
