<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Plugin\User\Edit;

use Magento\Framework\App\Request\Http;
use Magento\User\Controller\Adminhtml\User\Save;
use Magento\User\Model\UserFactory;
use Visus\AdminSsoLogin\Service\Sso\ManagedFields;

/**
 * Keeps what single sign-on manages when an admin saves the user edit form of an admin user.
 *
 * The form disables the managed fields, so the browser does not post them. But the save action of Magento replaces the
 * user data with the posted data. Thus the plugin puts the stored value of each managed field back in the post, and a
 * forged value has no effect. The plugin removes the new password, because the user has no password of their own. When
 * a provider sets the role at each login, the stored role stays, because the next login undoes a change.
 */
readonly class KeepManagedFields
{
    private const array PASSWORD_PARAMS = ['password', 'password_confirmation'];
    private const string ROLES_PARAM = 'roles';

    /**
     * @param UserFactory $userFactory
     * @param ManagedFields $managedFields
     */
    public function __construct(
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
        $request = $subject->getRequest();
        $userId = (int)$request->getParam('user_id');
        if ($userId <= 0 || !$request instanceof Http) {
            return null;
        }

        $user = $this->userFactory->create()->load($userId);
        $managedFields = $user->getId() ? $this->managedFields->getFields($user) : [];
        if (!$managedFields) {
            return null;
        }

        // The save action reads the post values, not the params.
        foreach ($managedFields as $field) {
            $request->setPostValue($field, $user->getData($field) ?? '');
        }

        foreach (self::PASSWORD_PARAMS as $param) {
            $request->setPostValue($param, '');
        }

        if ($this->managedFields->isRoleManaged($user)) {
            // A user without a role keeps no role. An empty array does this, because for null the request gives the
            // posted roles.
            $roleId = (int)$user->getRole()->getId();
            $request->setParam(self::ROLES_PARAM, $roleId > 0 ? [$roleId] : []);
            $request->setPostValue(self::ROLES_PARAM, $roleId > 0 ? [$roleId] : []);
        }

        return null;
    }
}
