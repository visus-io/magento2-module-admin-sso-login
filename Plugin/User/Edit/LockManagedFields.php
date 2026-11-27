<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Plugin\User\Edit;

use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\User\Block\User\Edit\Tab\Main;
use Magento\User\Model\UserFactory;
use Visus\AdminSsoLogin\Service\Form\ManagedFieldsLock;
use Visus\AdminSsoLogin\Service\Sso\ManagedFields;

/**
 * Locks the fields that single sign-on manages on the user edit form of an admin user.
 *
 * The plugin uses the stored data of the edited user, because the form can hold the data of a failed save. The form of
 * a new user does not change, because Magento requires its password. IdentityVerificationButton does the check of the
 * current password, which is the password of the logged in admin user.
 */
readonly class LockManagedFields
{
    private const string BASE_FIELDSET = 'base_fieldset';

    /**
     * @param UserFactory $userFactory
     * @param ManagedFields $managedFields
     * @param ManagedFieldsLock $managedFieldsLock
     */
    public function __construct(
        private UserFactory $userFactory,
        private ManagedFields $managedFields,
        private ManagedFieldsLock $managedFieldsLock
    ) {
    }

    /**
     * Lock the managed fields before the form renders.
     *
     * @param Main $subject
     * @return null
     */
    public function beforeGetFormHtml(Main $subject)
    {
        $form = $subject->getForm();
        $userId = (int)$subject->getRequest()->getParam('user_id');
        if (!is_object($form) || $userId <= 0) {
            return null;
        }

        $user = $this->userFactory->create()->load($userId);
        $managedFields = $user->getId() ? $this->managedFields->getFields($user) : [];
        $fieldset = $form->getElement(self::BASE_FIELDSET);
        if (!$managedFields || !$fieldset instanceof Fieldset) {
            return null;
        }

        $this->managedFieldsLock->lock(
            $fieldset,
            $managedFields,
            __('The identity provider manages some details of this user. Change them there.')
        );

        return null;
    }
}
