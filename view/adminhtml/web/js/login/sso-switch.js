/**
 * Single sign-on switch of the admin login form.
 *
 * When the username is an email address of an SSO domain, the form disables the password and hides the forgotten
 * password link. Its button then starts the SSO login at the provider of the domain. Only the domain goes to the
 * server, so the answer does not tell if an account exists.
 */
define([
    'jquery',
    'mage/translate'
], function ($, $t) {
    'use strict';

    var DELAY = 300,
        SSO_CLASS = 'visus-sso-login';

    /**
     * Get the normalized domain of an email address, or an empty string when the value has no domain.
     *
     * @param {String} value
     * @returns {String}
     */
    function domainOf(value) {
        var at = value.lastIndexOf('@');

        return at < 0 ? '' : value.slice(at + 1).trim().toLowerCase().replace(/\.+$/, '');
    }

    return function (config, element) {
        var $form = $(element),
            $username = $form.find('#username'),
            $password = $form.find('#login'),
            $passwordField = $form.find('.field-password'),
            $label = $form.find('.action-login span'),
            $forgot = $form.find('.action-forgotpassword').closest('.links'),
            signInLabel = $label.text(),
            answers = {},
            ssoUrl = null,
            bypass = false,
            timer = null,
            lookup,
            apply,
            update;

        /**
         * Ask the server if the domain logs in through SSO.
         *
         * For a failed request, the answer is no, and the switch does not keep this answer. Thus the password login
         * stays available.
         *
         * @param {String} domain
         * @returns {jQuery.Promise}
         */
        lookup = function (domain) {
            var deferred = $.Deferred();

            if (Object.prototype.hasOwnProperty.call(answers, domain)) {
                return deferred.resolve(answers[domain]).promise();
            }

            $.ajax({
                url: config.lookupUrl,
                type: 'GET',
                data: {domain: domain},
                dataType: 'json',
                global: false
            }).done(function (response) {
                answers[domain] = response && response.sso === true && typeof response.url === 'string'
                    ? response.url
                    : null;
                deferred.resolve(answers[domain]);
            }).fail(function () {
                deferred.resolve(null);
            });

            return deferred.promise();
        };

        /**
         * Show the SSO form when there is a login URL, else the password form.
         *
         * @param {String|null} url
         */
        apply = function (url) {
            var sso = url !== null;

            ssoUrl = url;
            $form.toggleClass(SSO_CLASS, sso);
            $password.prop('disabled', sso);
            $passwordField.toggleClass('_disabled', sso);
            $forgot.toggle(!sso);
            $label.text(sso ? $t('Single Sign-On') : signInLabel);
        };

        /**
         * Switch the form to the answer for the current username.
         */
        update = function () {
            var domain = domainOf(String($username.val() || ''));

            window.clearTimeout(timer);
            if (domain === '') {
                apply(null);

                return;
            }
            lookup(domain).done(function (url) {
                // Ignore a late answer for a domain that the user changed.
                if (domainOf(String($username.val() || '')) === domain) {
                    apply(url);
                }
            });
        };

        $username.on('input', function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(update, DELAY);
        }).on('change blur', update);

        $form.on('submit', function (event) {
            var domain;

            if (bypass) {
                bypass = false;

                return;
            }
            if (ssoUrl !== null) {
                event.preventDefault();
                event.stopImmediatePropagation();
                window.location.assign(ssoUrl);

                return;
            }

            // Wait for the answer for a domain that the user typed immediately before the submit. Thus the form does
            // not post a password for an SSO domain.
            domain = domainOf(String($username.val() || ''));
            if (domain === '' || Object.prototype.hasOwnProperty.call(answers, domain)) {
                return;
            }
            event.preventDefault();
            event.stopImmediatePropagation();
            lookup(domain).done(function (url) {
                apply(url);
                if (url !== null) {
                    window.location.assign(url);

                    return;
                }
                bypass = true;
                $form.trigger('submit');
            });
        });

        update();
    };
});
