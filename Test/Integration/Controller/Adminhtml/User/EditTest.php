<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\User;

use Magento\Authorization\Test\Fixture\Role;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\User;
use Magento\User\Test\Fixture\User as UserFixture;
use Visus\AdminSsoLogin\Plugin\User\Edit\LockSyncedRole;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Test\Fixture\Identity;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

/**
 * Integration tests of the user edit form for admin users that single sign-on manages, as a password admin edits them.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class EditTest extends AbstractBackendController
{
    private const string NOTICE = 'The identity provider manages some details of this user.';
    private const string ROLE_NOTICE = 'The identity provider sets the role of this user at each sign-in.';

    /**
     * The settings of a provider that maps the email address and the first name, and the role without syncing it.
     */
    private const array SETTINGS = [
        Settings::ATTRIBUTE_MAPPING => ['email' => 'mail', 'firstname' => 'givenName'],
        Settings::ROLE_MAPPING => [
            Settings::ATTRIBUTE => 'groups',
            Settings::RULES => [[Settings::VALUE => 'admins', Settings::ROLE_ID => 1]],
            Settings::SYNC_ON_LOGIN => false,
        ],
    ];

    /**
     * The settings of a provider that also sets the role at each login.
     */
    private const array SYNCED_SETTINGS = [
        Settings::ATTRIBUTE_MAPPING => ['email' => 'mail', 'firstname' => 'givenName'],
        Settings::ROLE_MAPPING => [
            Settings::ATTRIBUTE => 'groups',
            Settings::RULES => [[Settings::VALUE => 'admins', Settings::ROLE_ID => 1]],
            Settings::SYNC_ON_LOGIN => true,
        ],
    ];

    #[
        DataFixture(Provider::class, ['settings' => self::SETTINGS], 'provider'),
        DataFixture(
            UserFixture::class,
            ['email' => 'linked@sso.example.org', 'firstname' => 'Ada', 'role_id' => 1],
            'user'
        ),
        DataFixture(
            Identity::class,
            ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
        ),
    ]
    public function testEditLocksManagedFieldsOfLinkedUser(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'));

        $this->dispatch('backend/admin/user/edit/user_id/' . $user->getId());

        $body = $this->getResponse()->getBody();

        $this->assertStringContainsString(self::NOTICE, $body);
        $this->assertMatchesRegularExpression('/<input[^>]*name="email"[^>]*disabled/', $body);
        $this->assertMatchesRegularExpression('/<input[^>]*name="username"[^>]*disabled/', $body);
        $this->assertMatchesRegularExpression('/<input[^>]*name="firstname"[^>]*disabled/', $body);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="lastname"[^>]*disabled/', $body);
        $this->assertStringNotContainsString('name="password"', $body);
        $this->assertStringNotContainsString('name="password_confirmation"', $body);
        $this->assertStringContainsString('name="current_password"', $body);
        $this->assertStringNotContainsString(self::ROLE_NOTICE, $body);
        $this->assertDoesNotMatchRegularExpression('/<input disabled="disabled" type="radio"/', $body);
    }

    #[
        DataFixture(Provider::class, ['settings' => self::SYNCED_SETTINGS], 'provider'),
        DataFixture(
            UserFixture::class,
            ['email' => 'linked@sso.example.org', 'firstname' => 'Ada', 'role_id' => 1],
            'user'
        ),
        DataFixture(
            Identity::class,
            ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
        ),
    ]
    public function testEditLocksSyncedRole(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'));

        $this->dispatch('backend/admin/user/edit/user_id/' . $user->getId());

        $body = $this->getResponse()->getBody();

        $this->assertStringContainsString(self::ROLE_NOTICE, $body);
        $this->assertStringContainsString('class="' . LockSyncedRole::CONTAINER_CLASS . '"', $body);
        $this->assertMatchesRegularExpression('/<input disabled="disabled" type="radio" name="roles\[\]"/', $body);
    }

    #[
        DataFixture(UserFixture::class, ['email' => 'plain@example.org', 'firstname' => 'Ada', 'role_id' => 1], 'user'),
    ]
    public function testEditKeepsFormOfUnmanagedUser(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'));

        $this->dispatch('backend/admin/user/edit/user_id/' . $user->getId());

        $body = $this->getResponse()->getBody();

        $this->assertStringNotContainsString(self::NOTICE, $body);
        $this->assertStringContainsString('name="password"', $body);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="email"[^>]*disabled/', $body);
    }

    #[
        DataFixture(Provider::class, ['settings' => self::SYNCED_SETTINGS], 'provider'),
        DataFixture(
            UserFixture::class,
            ['email' => 'linked@sso.example.org', 'firstname' => 'Ada', 'role_id' => 1],
            'user'
        ),
        DataFixture(
            Identity::class,
            ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
        ),
    ]
    public function testRolesGridReloadOnlyDisablesSyncedRole(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'));

        $this->dispatch('backend/admin/user/rolesGrid/user_id/' . $user->getId());

        $body = $this->getResponse()->getBody();

        $this->assertMatchesRegularExpression('/<input disabled="disabled" type="radio" name="roles\[\]"/', $body);
        $this->assertStringNotContainsString(LockSyncedRole::CONTAINER_CLASS, $body);
        $this->assertStringNotContainsString(self::ROLE_NOTICE, $body);
    }

    #[DataFixture(Provider::class, ['settings' => self::SYNCED_SETTINGS], 'provider')]
    public function testNewUserFormIsNotLocked(): void
    {
        $this->dispatch('backend/admin/user/new');

        $body = $this->getResponse()->getBody();

        $this->assertStringNotContainsString(self::NOTICE, $body);
        $this->assertStringNotContainsString(self::ROLE_NOTICE, $body);
        $this->assertStringContainsString('name="password"', $body);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="email"[^>]*disabled/', $body);
        $this->assertDoesNotMatchRegularExpression('/<input disabled="disabled" type="radio"/', $body);
    }

    #[
        DataFixture(Provider::class, ['settings' => self::SYNCED_SETTINGS], 'provider'),
        DataFixture(
            UserFixture::class,
            ['email' => 'linked@sso.example.org', 'firstname' => 'Ada', 'role_id' => 1],
            'user'
        ),
        DataFixture(
            Identity::class,
            ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
        ),
        DataFixture(Role::class, as: 'role'),
    ]
    public function testSaveKeepsManagedFieldsAndSyncedRole(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'));
        $hash = $user->getPassword();

        $username = $user->getUserName();

        $this->postSave($user, [
            'username' => 'renamed',
            'firstname' => 'Grace',
            'lastname' => 'Hopper',
            'email' => 'other@example.org',
            'password' => 'newPassword456',
            'password_confirmation' => 'newPassword456',
            'roles' => [DataFixtureStorageManager::getStorage()->get('role')->getId()],
        ]);

        $this->assertSessionMessages($this->containsEqual('You saved the user.'), MessageInterface::TYPE_SUCCESS);

        $saved = $this->reload($user);
        $this->assertSame('linked@sso.example.org', $saved->getEmail());
        $this->assertSame($username, $saved->getUserName());
        $this->assertSame('Ada', $saved->getFirstName());
        $this->assertSame('Hopper', $saved->getLastName());
        $this->assertSame($hash, $saved->getPassword());
        $this->assertSame(1, (int)$saved->getRole()->getId());
    }

    #[
        DataFixture(Provider::class, ['settings' => self::SETTINGS], 'provider'),
        DataFixture(
            UserFixture::class,
            ['email' => 'linked@sso.example.org', 'firstname' => 'Ada', 'role_id' => 1],
            'user'
        ),
        DataFixture(
            Identity::class,
            ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
        ),
        DataFixture(Role::class, as: 'role'),
    ]
    public function testSaveChangesRoleThatIsNotSynced(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'));
        $roleId = (int)DataFixtureStorageManager::getStorage()->get('role')->getId();

        $this->postSave($user, ['roles' => [$roleId]]);

        $this->assertSessionMessages($this->containsEqual('You saved the user.'), MessageInterface::TYPE_SUCCESS);
        $this->assertSame($roleId, (int)$this->reload($user)->getRole()->getId());
    }

    #[
        DataFixture(UserFixture::class, ['email' => 'plain@example.org', 'firstname' => 'Ada', 'role_id' => 1], 'user'),
    ]
    public function testSaveOfUnmanagedUserChangesFields(): void
    {
        $user = $this->reload(DataFixtureStorageManager::getStorage()->get('user'));

        $this->postSave($user, ['firstname' => 'Grace', 'email' => 'grace@example.org']);

        $this->assertSessionMessages($this->containsEqual('You saved the user.'), MessageInterface::TYPE_SUCCESS);

        $saved = $this->reload($user);
        $this->assertSame('grace@example.org', $saved->getEmail());
        $this->assertSame('Grace', $saved->getFirstName());
    }

    /**
     * Post the user edit form of the admin user, with the password of the logged in admin user.
     *
     * @param User $user
     * @param array<string,mixed> $post Changes to the stored values
     */
    private function postSave(User $user, array $post): void
    {
        $this->getRequest()->setMethod(Http::METHOD_POST)->setPostValue(array_merge([
            'user_id' => $user->getId(),
            'username' => $user->getUserName(),
            'firstname' => $user->getFirstName(),
            'lastname' => $user->getLastName(),
            'email' => $user->getEmail(),
            'interface_locale' => 'en_US',
            'is_active' => 1,
            'current_password' => Bootstrap::ADMIN_PASSWORD,
        ], $post));
        $this->dispatch('backend/admin/user/save');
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
