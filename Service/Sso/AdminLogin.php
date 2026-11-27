<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Sso;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Security\Model\AdminSessionsManager;
use Magento\Security\Model\UserExpirationManager;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;

/**
 * Logs an admin user in after an SSO login, without a password.
 *
 * The steps are the steps of a password login in Magento\Backend\Model\Auth::login(), without the password check. The
 * class does not dispatch the events of the password check, because the captcha observers refuse the login.
 */
readonly class AdminLogin
{
    /**
     * @param AuthSession $authSession
     * @param SsoSession $ssoSession
     * @param UserFactory $userFactory
     * @param UserResource $userResource
     * @param AdminSessionsManager $adminSessionsManager
     * @param UserExpirationManager $userExpirationManager
     * @param EventManager $eventManager
     */
    public function __construct(
        private AuthSession $authSession,
        private SsoSession $ssoSession,
        private UserFactory $userFactory,
        private UserResource $userResource,
        private AdminSessionsManager $adminSessionsManager,
        private UserExpirationManager $userExpirationManager,
        private EventManager $eventManager
    ) {
    }

    /**
     * Log an admin user in.
     *
     * @param User $user
     * @param ProviderInterface $provider
     * @param bool $isPhishingResistant True if the IdP authenticated the user with a phishing-resistant method
     * @throws LoginException When the admin user may not log in
     */
    public function login(User $user, ProviderInterface $provider, bool $isPhishingResistant): void
    {
        // The session keeps the user, and saves it when its ACL changes. A user that the module created in this request
        // is still new, and a new user needs a password. Thus the session receives a user from the database.
        $user = $this->loadUser((int)$user->getId());
        $reason = $this->getRefusal($user);
        if ($reason !== null) {
            throw new LoginException($reason);
        }

        $this->userResource->recordLogin($user);
        $this->authSession->setUser($user);
        $this->authSession->processLogin();
        $this->ssoSession->start((int)$provider->getProviderId(), $isPhishingResistant);
        $this->adminSessionsManager->processLogin();
        $this->eventManager->dispatch('backend_auth_user_login_success', ['user' => $user]);
    }

    /**
     * Get why an admin user may not log in.
     *
     * @param User $user An admin user loaded from the database
     * @return string|null Null when the user may log in
     */
    public function getRefusal(User $user): ?string
    {
        $lockExpires = (string)$user->getData('lock_expires');

        return match (true) {
            !$user->getIsActive() => 'The admin user is inactive.',
            $lockExpires !== '' && strtotime($lockExpires . ' UTC') > time() => 'The admin user is locked.',
            !$user->hasAssigned2Role($user) => 'The admin user has no role.',
            $this->userExpirationManager->isUserExpired((string)$user->getId()) => 'The admin user has expired.',
            default => null,
        };
    }

    /**
     * Load an admin user from the database.
     *
     * @param int $userId
     * @throws LoginException When the user does not exist
     */
    private function loadUser(int $userId): User
    {
        $user = $this->userFactory->create();
        $this->userResource->load($user, $userId);
        if (!$user->getId()) {
            throw new LoginException('The admin user does not exist.');
        }

        return $user;
    }
}
