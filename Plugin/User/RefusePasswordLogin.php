<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Plugin\User;

use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;

/**
 * Refuses a password login of an admin user that single sign-on manages.
 *
 * Each password login of an admin user goes through User::authenticate(). This includes the admin login form, the admin
 * token of the web API and all other code. An SSO login does not use this method, so it continues to work. The plugin
 * refuses only a correct password. A wrong password keeps the generic error of Magento, so the message does not tell
 * which users SSO manages.
 */
readonly class RefusePasswordLogin
{
    /**
     * @param ManagedUser $managedUser
     */
    public function __construct(
        private ManagedUser $managedUser
    ) {
    }

    /**
     * Refuse the login when the password is correct and SSO manages the user.
     *
     * @param User $subject
     * @param bool $result
     * @return bool
     * @throws AuthenticationException
     * @throws LocalizedException When the module cannot read the linked identities
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterAuthenticate(User $subject, $result)
    {
        if (!$result || !$this->managedUser->isManaged($subject)) {
            return $result;
        }

        // A refused authentication leaves no user loaded, as User::authenticate() does.
        $subject->unsetData();

        throw new AuthenticationException(
            __('This account signs in through single sign-on. Enter your email address to sign in.')
        );
    }
}
