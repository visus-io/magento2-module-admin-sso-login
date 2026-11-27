/**
 * Identity verification button of a form, for an admin user that single sign-on manages, in place of the current
 * password.
 */
define([
    'uiElement'
], function (Element) {
    'use strict';

    return Element.extend({
        defaults: {
            template: 'Visus_AdminSsoLogin/form/element/reauth-button',
            visible: false,
            url: ''
        }
    });
});
