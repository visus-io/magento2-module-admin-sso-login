/**
 * Mass actions of a grid whose actions each need the admin user to verify their identity, such as the providers.
 *
 * The identity check replaces the confirmation of an action, and shows its message.
 */
define([
    'underscore',
    'Magento_Ui/js/grid/massactions',
    'Visus_AdminSsoLogin/js/identity-check'
], function (_, Massactions, identityCheck) {
    'use strict';

    return Massactions.extend({
        /**
         * Apply an action to the selected records, after the identity check.
         *
         * @param {String} actionIndex
         * @returns {Object}
         */
        applyAction: function (actionIndex) {
            var data = this.getSelections(),
                action = this.getAction(actionIndex);

            if (!data.total || !action) {
                return this._super(actionIndex);
            }

            identityCheck.ask({
                title: action.confirm ? action.confirm.title : action.label,
                message: action.confirm ? action.confirm.message : ''
            }).done(function (password) {
                this.defaultCallback(action, _.extend({}, data, {
                    params: _.extend({}, data.params, {'current_password': password})
                }));
            }.bind(this));
            this.close();

            return this;
        }
    });
});
