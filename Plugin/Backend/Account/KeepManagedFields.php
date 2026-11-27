<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Plugin\Backend\Account;

use Magento\Backend\Controller\Adminhtml\System\Account\Save;
use Magento\Backend\Model\Auth\Session;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;
use Visus\AdminSsoLogin\Service\Sso\ManagedFields;

/**
 * Keeps the fields that single sign-on manages when a user saves My Account.
 *
 * The form disables the managed fields, so the browser does not post them. But the save action of Magento sets all core
 * fields from the request. Thus the plugin puts the stored value of each managed field back in the request, and a
 * forged value has no effect. The plugin removes the new password, because the user has no password of their own.
 */
readonly class KeepManagedFields
{
    private const array PASSWORD_PARAMS = ['password', 'password_confirmation'];

    /**
     * @param Session $authSession
     * @param UserFactory $userFactory
     * @param ManagedFields $managedFields
     */
    public function __construct(
        private Session $authSession,
        private UserFactory $userFactory,
        private ManagedFields $managedFields
    ) {
    }

    /**
     * Put the stored values of the managed fields in the request.
     *
     * @param Save $subject
     * @return null
     */
    public function beforeExecute(Save $subject)
    {
        $sessionUser = $this->authSession->getUser();
        if (!$sessionUser instanceof User || !$sessionUser->getId()) {
            return null;
        }

        // The stored user, because the copy in the session can be out of date.
        $user = $this->userFactory->create()->load($sessionUser->getId());
        $managedFields = $this->managedFields->getFields($user);
        if (!$managedFields) {
            return null;
        }

        // For a null param, the request gives the posted value. Thus a missing value becomes an empty string.
        $request = $subject->getRequest();
        foreach ($managedFields as $field) {
            $request->setParam($field, $user->getData($field) ?? '');
        }

        foreach (self::PASSWORD_PARAMS as $param) {
            $request->setParam($param, '');
        }

        return null;
    }
}
