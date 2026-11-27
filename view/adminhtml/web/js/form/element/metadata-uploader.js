/**
 * File uploader that imports IdP metadata into the provider form.
 *
 * The server reads the file and returns the form values of each identity provider in it. The uploader fills in the form
 * with the values of one provider, and closes its modal. It keeps no file. The admin examines the values, then saves
 * the provider as usual.
 */
define([
    'underscore',
    'uiRegistry',
    'Magento_Ui/js/form/element/file-uploader',
    'Visus_AdminSsoLogin/js/model/attribute-suggestions',
    'Magento_Ui/js/modal/alert',
    'mage/translate'
], function (_, registry, FileUploader, suggestions, alert, $t) {
    'use strict';

    return FileUploader.extend({
        defaults: {
            modalName: '${ $.ns }.${ $.ns }.import_metadata_modal',
            fieldsetName: '${ $.ns }.${ $.ns }.identity_provider',
            mappingFieldsetNames: [
                '${ $.ns }.${ $.ns }.attribute_mapping',
                '${ $.ns }.${ $.ns }.role_mapping'
            ],
            entityIdScope: 'data.idp_entity_id',
            nameScope: 'data.name'
        },

        /**
         * Fill in the form with the values that the server read from the file.
         *
         * @param {Object} event
         * @param {Object} data
         */
        onFileUploaded: function (event, data) {
            var result = data.result || {},
                filename = result.name || data.files[0].name,
                provider;

            if (result.error) {
                this.aggregateError(filename, result.error);

                return;
            }

            provider = this.chooseProvider(result.providers || []);
            if (provider.error) {
                this.aggregateError(filename, provider.error);

                return;
            }

            this.applyValues(provider.values || {});
            suggestions(provider['available_attributes'] || []);
            registry.get(this.modalName, function (modal) {
                modal.closeModal();
            });
            registry.get(this.fieldsetName, function (fieldset) {
                fieldset.opened(true);
            });
            if (suggestions().length) {
                _.each(this.mappingFieldsetNames, function (name) {
                    registry.get(name, function (fieldset) {
                        fieldset.opened(true);
                    });
                });
            }
            this.showWarnings(provider.warnings || []);
        },

        /**
         * Choose the provider to import: the only one, or the one with the entity ID of the form.
         *
         * @param {Array} providers
         * @returns {Object} The provider, or an object with an error
         */
        chooseProvider: function (providers) {
            var entityId = String(this.source.get(this.entityIdScope) || '').trim(),
                provider;

            if (providers.length === 1) {
                return providers[0];
            }

            provider = _.findWhere(providers, {
                'entity_id': entityId
            });

            return provider || {
                // The phrase must stay one string literal so i18n:collect-phrases finds it.
                // eslint-disable-next-line max-len
                error: $t('The file describes %1 identity providers. Enter the IdP Entity ID of the provider to import. Then import the file again.')
                    .replace('%1', providers.length)
            };
        },

        /**
         * Set the values in the form. Set the name and the attribute mapping only where the form has no value, so the
         * import keeps the data that the admin entered.
         *
         * @param {Object} values The values by data scope, such as "settings.want_assertions_signed"
         */
        applyValues: function (values) {
            _.each(values, function (value, scope) {
                var path = 'data.' + scope,
                    keepsValue = path === this.nameScope || this.isMappingScope(scope);

                if (keepsValue && String(this.source.get(path) || '').trim() !== '') {
                    return;
                }
                this.source.set(path, value);
            }, this);
        },

        /**
         * Tell if a data scope is a field of the attribute mapping or the group attribute.
         *
         * @param {String} scope
         * @returns {Boolean}
         */
        isMappingScope: function (scope) {
            return scope.indexOf('settings.attribute_mapping.') === 0 || scope === 'settings.role_mapping.attribute';
        },

        /**
         * Show what the admin must check before the save.
         *
         * @param {Array} warnings
         */
        showWarnings: function (warnings) {
            if (!warnings.length) {
                return;
            }

            alert({
                title: $t('Check the Imported Values'),
                content: '<ul>' + _.map(warnings, function (warning) {
                    return '<li>' + _.escape(warning) + '</li>';
                }).join('') + '</ul>'
            });
        }
    });
});
