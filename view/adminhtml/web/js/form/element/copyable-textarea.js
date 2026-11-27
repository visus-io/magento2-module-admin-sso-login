/**
 * Textarea with a button that copies its value to the clipboard.
 *
 * The button also works when the textarea is disabled, such as the certificate of a saved key.
 */
define([
    'Magento_Ui/js/form/element/textarea',
    'mage/translate'
], function (Textarea, $t) {
    'use strict';

    return Textarea.extend({
        defaults: {
            elementTmpl: 'Visus_AdminSsoLogin/form/element/copyable-textarea',
            copyLabel: $t('Copy'),
            copiedLabel: $t('Copied'),
            copyFailedLabel: $t('Copy failed'),
            copyStatus: '',
            statusTimeout: 2000
        },

        /** @inheritdoc */
        initObservable: function () {
            this._super().observe(['copyStatus']);

            return this;
        },

        /**
         * Get the button label.
         *
         * @returns {String}
         */
        getCopyButtonLabel: function () {
            return this.copyStatus() || this.copyLabel;
        },

        /**
         * Copy the value to the clipboard.
         */
        copy: function () {
            var text = String(this.value() || '');

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(
                    this.showStatus.bind(this, this.copiedLabel),
                    this.copyWithSelection.bind(this, text)
                );

                return;
            }

            this.copyWithSelection(text);
        },

        /**
         * Copy the text through a hidden textarea, for browsers without the Clipboard API.
         *
         * @param {String} text
         */
        copyWithSelection: function (text) {
            var helper = document.createElement('textarea'),
                copied = false;

            helper.value = text;
            helper.setAttribute('readonly', '');
            helper.style.position = 'fixed';
            helper.style.opacity = '0';
            document.body.appendChild(helper);
            helper.select();

            try {
                copied = document.execCommand('copy');
            } catch (e) {
                copied = false;
            }
            document.body.removeChild(helper);

            this.showStatus(copied ? this.copiedLabel : this.copyFailedLabel);
        },

        /**
         * Show a status in the button for a moment.
         *
         * @param {String} status
         */
        showStatus: function (status) {
            this.copyStatus(status);
            clearTimeout(this.statusTimer);
            this.statusTimer = setTimeout(this.copyStatus.bind(this, ''), this.statusTimeout);
        }
    });
});
