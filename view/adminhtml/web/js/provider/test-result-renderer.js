/**
 * Renders the result of a test of an identity provider, for the modal of the provider form and for the popup.
 */
define([
    'underscore',
    'mage/template',
    'mage/translate',
    'text!Visus_AdminSsoLogin/template/provider/test-result.html'
], function (_, mageTemplate, $t, template) {
    'use strict';

    var render = mageTemplate(template);

    /**
     * Render a result.
     *
     * @param {Object} result
     * @returns {String} HTML in which the renderer escaped all values
     */
    return function (result) {
        return render({
            data: _.extend({attributes: [], verified: false, success: false}, result),
            $t: $t,
            _: _
        });
    };
});
