<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\System;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Message\MessageInterface;
use Magento\Security\Model\Plugin\Auth as SecurityAuthPlugin;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\User;
use Magento\User\Test\Fixture\User as UserFixture;
use Visus\AdminSsoLogin\Plugin\Backend\IdentityVerificationButton;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\Sso\Reauth;
use Visus\AdminSsoLogin\Test\Fixture\Identity;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

/**
 * Integration tests of My Account for admin users that single sign-on manages.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class AccountTest extends AbstractBackendController
{
    /**
     * The settings of a provider that maps the email address and the first name.
     */
    private const array SETTINGS = [Settings::ATTRIBUTE_MAPPING => ['email' => 'mail', 'firstname' => 'givenName']];

    /**
     * The admin user that the provider links.
     */
    private const array USER = [
        'username' => 'linked',
        'firstname' => 'Ada',
        'lastname' => 'Lovelace',
        'email' => 'linked@sso.example.org',
        'role_id' => 1,
    ];

    private const string NOTICE = 'Your identity provider manages some details of this account.';
    private const string INVALID_PASSWORD
        = 'The password entered for the current user is invalid. Verify the password and try again.';
    private const string REAUTH_REQUIRED = 'Verify your identity with your identity provider, and try again.';

    #[
        DataFixture(Provider::class, ['settings' => self::SETTINGS], 'provider'),
        DataFixture(UserFixture::class, self::USER, 'user'),
        DataFixture(
            Identity::class,
            ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
        ),
    ]
    public function testIndexLocksManagedFieldsOfLinkedUser(): void
    {
        $this->loginAs($this->reload(DataFixtureStorageManager::getStorage()->get('user')));

        $this->dispatch('backend/admin/system_account/index');

        $body = $this->getResponse()->getBody();

        $this->assertStringContainsString(self::NOTICE, $body);
        $this->assertStringContainsString('id="' . IdentityVerificationButton::BUTTON_FIELD . '"', $body);
        // The button starts the re-authentication with its script.
        $this->assertMatchesRegularExpression(
            '#"Visus_AdminSsoLogin\\\\/js\\\\/reauth\\\\/verify-button":\{"url":"[^"]*visus_sso\\\\/reauth\\\\/start#',
            html_entity_decode($body, ENT_QUOTES | ENT_HTML5)
        );
        $this->assertMatchesRegularExpression(
            '/<input(?=[^>]*name="current_password")(?=[^>]*type="hidden")[^>]*>/',
            $body
        );
        // A required class makes the form refuse the hidden placeholder before it posts.
        $this->assertDoesNotMatchRegularExpression(
            '/<input(?=[^>]*name="current_password")(?=[^>]*required-entry)[^>]*>/',
            $body
        );
        $this->assertStringNotContainsString('name="password"', $body);
        $this->assertMatchesRegularExpression('/<input[^>]*name="email"[^>]*disabled/', $body);
        $this->assertMatchesRegularExpression('/<input[^>]*name="username"[^>]*disabled/', $body);
        $this->assertMatchesRegularExpression('/<input[^>]*name="firstname"[^>]*disabled/', $body);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="lastname"[^>]*disabled/', $body);
        $this->assertStringContainsString('id="save"', $body);
    }

    public function testIndexKeepsFormOfOtherUser(): void
    {
        $this->dispatch('backend/admin/system_account/index');

        $body = $this->getResponse()->getBody();

        $this->assertStringNotContainsString(self::NOTICE, $body);
        $this->assertStringNotContainsString(IdentityVerificationButton::BUTTON_FIELD, $body);
        $this->assertMatchesRegularExpression(
            '/<input(?=[^>]*name="current_password")(?=[^>]*type="password")[^>]*>/',
            $body
        );
        $this->assertStringContainsString('name="password"', $body);
    }

    #[
        DataFixture(Provider::class, ['settings' => self::SETTINGS], 'provider'),
        DataFixture(UserFixture::class, self::USER, 'user'),
        DataFixture(
            Identity::class,
            ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
        ),
    ]
    public function testSaveWithoutReauthIsRefused(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'));
        $this->loginAs($user);

        $this->postSave([
            'username' => 'linked',
            'firstname' => 'Ada',
            'lastname' => 'Hopper',
            'current_password' => IdentityVerificationButton::PASSWORD_PLACEHOLDER,
        ]);

        $this->assertSessionMessages($this->containsEqual(self::REAUTH_REQUIRED), MessageInterface::TYPE_ERROR);
        $this->assertSame('Lovelace', $this->reload($user)->getLastName());
    }

    #[
        DataFixture(Provider::class, ['settings' => self::SETTINGS], 'provider'),
        DataFixture(UserFixture::class, self::USER, 'user'),
        DataFixture(
            Identity::class,
            ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
        ),
    ]
    public function testSaveAfterReauthKeepsManagedFields(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'));
        $hash = $user->getPassword();
        $this->loginAs($user);
        $this->_objectManager->get(Reauth::class)->markVerified();

        $this->postSave([
            'username' => 'renamed',
            'firstname' => 'Grace',
            'lastname' => 'Hopper',
            'email' => 'other@example.org',
            'password' => 'newPassword456',
            'password_confirmation' => 'newPassword456',
            'current_password' => IdentityVerificationButton::PASSWORD_PLACEHOLDER,
        ]);

        $this->assertSame([], $this->getMessages(MessageInterface::TYPE_ERROR));
        $this->assertFalse($this->_objectManager->get(Reauth::class)->isVerified((int)$user->getId()));

        $saved = $this->reload($user);
        $this->assertSame('linked@sso.example.org', $saved->getEmail());
        $this->assertSame('linked', $saved->getUserName());
        $this->assertSame('Ada', $saved->getFirstName());
        $this->assertSame('Hopper', $saved->getLastName());
        $this->assertSame($hash, $saved->getPassword());
    }

    public function testSaveOfOtherUserStillChecksIdentity(): void
    {
        $this->postSave([
            'username' => $this->_session->getUser()->getUserName(),
            'firstname' => 'Grace',
            'lastname' => 'Hopper',
            'email' => $this->_session->getUser()->getEmail(),
            'current_password' => 'wrongPassword1',
        ]);

        $this->assertSessionMessages(
            $this->containsEqual(self::INVALID_PASSWORD),
            MessageInterface::TYPE_ERROR
        );
        $this->assertNotSame('Hopper', $this->reload($this->_session->getUser())->getLastName());
    }

    /**
     * Put the admin user in the admin session, as an SSO login does. The module refuses a password login of the user.
     *
     * @param User $user
     */
    private function loginAs(User $user): void
    {
        $this->_session->setUser($user);
        $this->_objectManager->get(SecurityAuthPlugin::class)->afterLogin($this->_auth);
    }

    /**
     * Post the My Account form.
     *
     * @param array<string,string> $post
     */
    private function postSave(array $post): void
    {
        $this->getRequest()->setMethod(Http::METHOD_POST)->setPostValue($post);
        $this->dispatch('backend/admin/system_account/save');
    }

    /**
     * Load an admin user again from the database.
     *
     * @param User $user
     */
    private function reload(User $user): User
    {
        return $this->_objectManager->create(User::class)->load($user->getId());
    }
}
