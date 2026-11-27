/**
 * Input of an IdP attribute name that suggests the attributes of the imported metadata.
 */
define([
    'Magento_Ui/js/form/element/abstract',
    'Visus_AdminSsoLogin/js/model/attribute-suggestions'
], function (Abstract, suggestions) {
    'use strict';

    return Abstract.extend({
        defaults: {
            elementTmpl: 'Visus_AdminSsoLogin/form/element/attribute-input'
        },

        /** @inheritdoc */
        initialize: function () {
            this._super();
            this.suggestions = suggestions;
            this.suggestionsId = this.uid + '-suggestions';

            return this;
        },

        /**
         * Get the label of a suggestion: its friendly name, if it differs from its name.
         *
         * @param {Object} suggestion
         * @returns {String}
         */
        getSuggestionLabel: function (suggestion) {
            return suggestion['friendly_name'] && suggestion['friendly_name'] !== suggestion.name
                ? suggestion['friendly_name']
                : '';
        }
    });
});
