<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Plugin\Backend\Account;

use Magento\Backend\Block\System\Account\Edit\Form;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Service\Form\ManagedFieldsLock;
use Visus\AdminSsoLogin\Service\Sso\ManagedFields;

/**
 * Locks the fields of My Account that single sign-on manages.
 *
 * The user has no password of their own, so the plugin removes the new password fields from the form.
 * IdentityVerificationButton replaces the check of the current password. The plugin disables the managed fields, and a
 * notice tells the user that the identity provider manages them. The admin can edit and save the other fields, such as
 * the fields of other modules.
 */
readonly class LockManagedFields
{
    public const string NOTICE_FIELD = ManagedFieldsLock::NOTICE_FIELD;

    private const string BASE_FIELDSET = 'base_fieldset';

    /**
     * @param Session $authSession
     * @param ManagedFields $managedFields
     * @param ManagedFieldsLock $managedFieldsLock
     */
    public function __construct(
        private Session $authSession,
        private ManagedFields $managedFields,
        private ManagedFieldsLock $managedFieldsLock
    ) {
    }

    /**
     * Lock the managed fields before the form renders.
     *
     * @param Form $subject
     * @return null
     */
    public function beforeGetFormHtml(Form $subject)
    {
        $form = $subject->getForm();
        $user = $this->authSession->getUser();
        if (!is_object($form) || !$user instanceof User) {
            return null;
        }

        $managedFields = $this->managedFields->getFields($user);
        $fieldset = $form->getElement(self::BASE_FIELDSET);
        if (!$managedFields || !$fieldset instanceof Fieldset) {
            return null;
        }

        $this->managedFieldsLock->lock(
            $fieldset,
            $managedFields,
            __('Your identity provider manages some details of this account. Change them there.')
        );

        return null;
    }
}
