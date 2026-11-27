<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Plugin\User;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\Error;
use Magento\Framework\Validator\Exception as ValidatorException;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;

/**
 * Refuses a new password for an admin user that single sign-on manages.
 *
 * Each save of an admin user validates the user first. Thus the plugin applies to the password reset link, the user
 * edit form, My Account and all other code that saves a password. These forms show the refusal as a validation error. A
 * new user still receives its password, because Magento needs one. Thus SSO provisioning continues to work.
 */
readonly class RefusePasswordChange
{
    /**
     * @param ManagedUser $managedUser
     */
    public function __construct(
        private ManagedUser $managedUser
    ) {
    }

    /**
     * Refuse the save when it changes the password of a user that SSO manages.
     *
     * @param User $subject
     * @return null
     * @throws ValidatorException
     * @throws LocalizedException
     */
    public function beforeValidateBeforeSave(User $subject)
    {
        // The same test as the protected User::_willSavePassword(), but without the new user.
        if ($subject->isObjectNew() || !$subject->hasData('password') || !$subject->dataHasChangedFor('password')) {
            return null;
        }

        if ($this->managedUser->isManaged($subject)) {
            $message = __(
                'This admin user signs in through single sign-on. You cannot change the password of this user.'
            );
            $exception = new ValidatorException($message);
            $exception->addMessage(new Error((string)$message));

            throw $exception;
        }

        return null;
    }
}
