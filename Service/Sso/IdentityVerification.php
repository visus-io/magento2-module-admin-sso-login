<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Backend\Model\Auth;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\State\UserLockedException;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Controller\Adminhtml\Reauth\Start;

/**
 * Verifies the identity of the logged in admin user before a sensitive change, as Magento does for a user or a role.
 *
 * The user enters their current password. A user that single sign-on manages has no password. This user verifies their
 * identity again at their identity provider, and RequireReauth accepts the identity check with the proof of this
 * re-authentication. As in Magento, the module logs out a user that the failed checks lock.
 */
readonly class IdentityVerification
{
    /**
     * The request parameter of the current password.
     */
    public const string PASSWORD_PARAM = 'current_password';

    /**
     * @param Auth $auth
     * @param ManagedUser $managedUser
     * @param UrlInterface $url
     */
    public function __construct(
        private Auth $auth,
        private ManagedUser $managedUser,
        private UrlInterface $url
    ) {
    }

    /**
     * Verify the identity of the logged in admin user, with the current password of a request.
     *
     * @param RequestInterface $request
     * @throws LocalizedException When the module cannot verify the identity
     */
    public function verify(RequestInterface $request): void
    {
        $user = $this->auth->getUser();
        if (!$user instanceof User || !$user->getId()) {
            throw new AuthenticationException(__('Log in to make this change.'));
        }

        try {
            $user->performIdentityCheck((string)$request->getParam(self::PASSWORD_PARAM));
        } catch (UserLockedException $exception) {
            $this->auth->logout();

            throw $exception;
        }
    }

    /**
     * Tell if single sign-on manages the logged in admin user, who then verifies their identity at the provider.
     */
    public function isManaged(): bool
    {
        $user = $this->auth->getUser();

        try {
            return $user instanceof User && $this->managedUser->isManaged($user);
        } catch (LocalizedException) {
            return false;
        }
    }

    /**
     * Get the URL that starts a re-authentication at the identity provider.
     */
    public function getReauthUrl(): string
    {
        return $this->url->getUrl(Start::ROUTE);
    }
}
