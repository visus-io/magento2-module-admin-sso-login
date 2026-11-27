/**
 * Select that fills in the attribute mapping and the group attribute with the names of a known identity provider.
 *
 * The select keeps no value. It applies the selected preset and shows what to configure in the IdP. Then it shows its
 * caption again.
 */
define([
    'underscore',
    'uiRegistry',
    'Magento_Ui/js/form/element/select',
    'Magento_Ui/js/modal/alert',
    'mage/translate'
], function (_, registry, Select, alert, $t) {
    'use strict';

    return Select.extend({
        defaults: {
            mappingScope: 'data.settings.attribute_mapping',
            mappedFields: ['email', 'firstname', 'lastname'],
            groupsScope: 'data.settings.role_mapping.attribute',
            roleFieldsetName: '${ $.ns }.${ $.ns }.role_mapping'
        },

        /** @inheritdoc */
        onUpdate: function (value) {
            var preset = value ? this.getOption(value) : null;

            this._super();
            if (!preset) {
                return;
            }

            // Clear each field that the preset does not map, so no name of a previous preset stays.
            _.each(this.mappedFields, function (field) {
                this.source.set(this.mappingScope + '.' + field, (preset.mapping || {})[field] || '');
            }, this);
            if (preset.groups) {
                this.source.set(this.groupsScope, preset.groups);
                registry.get(this.roleFieldsetName, function (fieldset) {
                    fieldset.opened(true);
                });
            }

            if (preset.note) {
                alert({
                    title: $t('Configure the IdP'),
                    content: _.escape(preset.note)
                });
            }

            _.defer(function () {
                this.value('');
            }.bind(this));
        }
    });
});
