/**
 * Row actions of a grid, where an action can need the admin user to verify their identity, such as the delete of a
 * provider.
 *
 * The identity check replaces the confirmation of such an action, and shows its message. The action posts the current
 * password, which is empty for a user that single sign-on manages.
 */
define([
    'mageUtils',
    'Magento_Ui/js/grid/columns/actions',
    'Visus_AdminSsoLogin/js/identity-check'
], function (utils, Actions, identityCheck) {
    'use strict';

    return Actions.extend({
        /**
         * Apply an action of a row, after the identity check if the action needs it.
         *
         * @param {String} actionIndex
         * @param {Number} rowIndex
         * @returns {Object}
         */
        applyAction: function (actionIndex, rowIndex) {
            var action = this.getAction(rowIndex, actionIndex);

            if (!action.identityCheck) {
                return this._super(actionIndex, rowIndex);
            }

            identityCheck.ask({
                title: action.confirm ? action.confirm.title : action.label,
                message: action.confirm ? action.confirm.message : ''
            }).done(function (password) {
                utils.submit({url: action.href, data: {'current_password': password}});
            });

            return this;
        }
    });
});
