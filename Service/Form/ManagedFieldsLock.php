<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Form;

use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\Escaper;
use Magento\Framework\Phrase;

/**
 * Locks the fields of an admin user form that single sign-on manages: My Account and the user edit form.
 *
 * The user has no password of their own, so the lock removes the new password fields from the fieldset. The lock
 * disables the managed fields, and a notice tells the user that the identity provider manages them. The user can
 * still edit the other fields, such as fields that other modules add.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class ManagedFieldsLock
{
    public const string NOTICE_FIELD = 'visus_sso_notice';

    private const array PASSWORD_FIELDS = ['password', 'confirmation'];

    /**
     * @param Escaper $escaper
     */
    public function __construct(
        private readonly Escaper $escaper
    ) {
    }

    /**
     * Lock the managed fields of the fieldset.
     *
     * @param Fieldset $fieldset
     * @param string[] $managedFields
     * @param Phrase $notice
     */
    public function lock(Fieldset $fieldset, array $managedFields, Phrase $notice): void
    {
        foreach (self::PASSWORD_FIELDS as $field) {
            $fieldset->removeField($field);
        }

        /** @var AbstractElement $element */
        foreach ($fieldset->getElements() as $element) {
            if (in_array($element->getData('name'), $managedFields, true)) {
                $element->setData('disabled', true);
                $element->setData('required', false);
                $element->setData('note', __('Your identity provider manages this field.'));
            }
        }

        $fieldset->addField(
            self::NOTICE_FIELD,
            'note',
            ['text' => '<div class="message message-notice">' . $this->escaper->escapeHtml($notice) . '</div>'],
            '^'
        );
    }
}
