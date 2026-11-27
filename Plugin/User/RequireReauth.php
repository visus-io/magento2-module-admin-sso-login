<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Plugin\User;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;
use Visus\AdminSsoLogin\Service\Sso\Reauth;

/**
 * Requires a recent re-authentication instead of the current password, for an admin user that single sign-on manages.
 *
 * Magento checks the current password before a save of My Account, a user, a role or an integration, and before the
 * delete of a user. A user that SSO manages has no password of their own. For this user, the check passes only with the
 * proof of a recent re-authentication in their admin session, and the check uses up this proof. The plugin never checks
 * the posted password, so a password cannot replace the re-authentication. All other users keep the password check.
 */
readonly class RequireReauth
{
    /**
     * @param Session $authSession
     * @param ManagedUser $managedUser
     * @param Reauth $reauth
     */
    public function __construct(
        private Session $authSession,
        private ManagedUser $managedUser,
        private Reauth $reauth
    ) {
    }

    /**
     * Check the re-authentication of a user that SSO manages, or the password of any other user.
     *
     * @param User $subject
     * @param callable $proceed
     * @param mixed $passwordString
     * @return User
     * @throws LocalizedException When a user that SSO manages has not verified their identity again
     */
    public function aroundPerformIdentityCheck(User $subject, callable $proceed, $passwordString)
    {
        if (!$this->isSessionUser($subject) || !$this->managedUser->isManaged($subject)) {
            return $proceed($passwordString);
        }

        // Do not use an AuthenticationException. The user and role saves replace its message with a message about the
        // password.
        if (!$this->reauth->consume((int)$subject->getId())) {
            throw new LocalizedException(
                __('Verify your identity with your identity provider, and try again.')
            );
        }

        return $subject;
    }

    /**
     * Tell if the user is the logged in admin user, whose identity the check verifies.
     *
     * @param User $user
     */
    private function isSessionUser(User $user): bool
    {
        $sessionUser = $this->authSession->getUser();

        return $sessionUser instanceof User
            && (int)$sessionUser->getId() > 0
            && (int)$sessionUser->getId() === (int)$user->getId();
    }
}
