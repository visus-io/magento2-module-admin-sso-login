/**
 * Button that posts a change after the admin user verifies their identity, such as the delete of a provider.
 */
define([
    'jquery',
    'mageUtils',
    'Visus_AdminSsoLogin/js/identity-check'
], function ($, utils, identityCheck) {
    'use strict';

    return function (config, element) {
        $(element).on('click', function (event) {
            event.preventDefault();
            identityCheck.ask({title: config.title, message: config.message}).done(function (password) {
                utils.submit({url: config.url, data: {'current_password': password}});
            });
        });
    };
});
