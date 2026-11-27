<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml;

use Magento\Security\Model\Plugin\Auth as SecurityAuthPlugin;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Service\Sso\Reauth;

/**
 * Logs in an admin user that a fixture creates, in place of the default test admin, and verifies their identity.
 *
 * The fixtures run before the default test admin logs in. A domain fixture that matches the email address of that admin
 * makes them an SSO user, who cannot log in with a password. Tests of an SSO user log in another user instead.
 *
 * @mixin \Magento\TestFramework\TestCase\AbstractBackendController
 */
trait ManagedAdminLogin
{
    /**
     * The email address of the admin user of the SSO_DOMAIN domain.
     */
    private const string SSO_EMAIL = 'own@sso.example.org';

    /**
     * The domain of the SSO_EMAIL admin user.
     */
    private const string SSO_DOMAIN = 'sso.example.org';

    /**
     * Log in the admin user of a fixture, with a recent re-authentication.
     *
     * @param string $fixture The name of the user fixture
     */
    private function loginAsManagedAdmin(string $fixture = 'admin'): User
    {
        $user = $this->_objectManager->create(User::class)
            ->load(DataFixtureStorageManager::getStorage()->get($fixture)->getId());
        $this->_session->setUser($user);
        $this->_objectManager->get(SecurityAuthPlugin::class)->afterLogin($this->_auth);
        $this->_objectManager->get(Reauth::class)->markVerified();

        return $user;
    }
}
