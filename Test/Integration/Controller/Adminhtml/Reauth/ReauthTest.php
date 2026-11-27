<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Reauth;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Message\MessageInterface;
use Magento\Security\Model\Plugin\Auth as SecurityAuthPlugin;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\User;
use Magento\User\Test\Fixture\User as UserFixture;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain as DomainResource;
use Visus\AdminSsoLogin\Plugin\Backend\IdentityVerificationButton;
use Visus\AdminSsoLogin\Service\Sso\Reauth;
use Visus\AdminSsoLogin\Service\Sso\ReauthResult;
use Visus\AdminSsoLogin\Service\Sso\ReauthResultStore;
use Visus\AdminSsoLogin\Service\Sso\RequestCookie;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;
use Visus\AdminSsoLogin\Test\Fixture\Identity;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

/**
 * Integration tests of the re-authentication of an admin user that single sign-on manages. The tests cover the Reauth
 * Start and Complete actions, and the identity check of the user save.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
#[
    DataFixture(Provider::class, ['code' => 'okta'], 'provider'),
    DataFixture(
        UserFixture::class,
        ['username' => 'linked', 'firstname' => 'Ada', 'email' => 'linked@sso.example.org', 'role_id' => 1],
        'user'
    ),
    DataFixture(
        Identity::class,
        ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
    ),
]
class ReauthTest extends AbstractBackendController
{
    /**
     * @var ProviderInterface
     */
    private ProviderInterface $provider;

    /**
     * @var User The admin user that the provider links
     */
    private User $linkedUser;

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        unset($_COOKIE[RequestCookie::NAME]);
        $fixtures = DataFixtureStorageManager::getStorage();
        $this->provider = $fixtures->get('provider');
        $this->linkedUser = $this->_objectManager->create(User::class)->load($fixtures->get('user')->getId());
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function tearDown(): void
    {
        unset($_COOKIE[RequestCookie::NAME]);
        parent::tearDown();
    }

    public function testStartSendsManagedUserToIdentityProvider(): void
    {
        $user = $this->loginAs($this->linkedUser);

        $this->dispatch('backend/visus_sso/reauth/start');

        $location = (string)$this->getResponse()->getHeader('Location')?->getFieldValue();
        $this->assertStringStartsWith('https://okta.example.com/sso?SAMLRequest=', $location);

        $requestId = $_COOKIE[RequestCookie::NAME] ?? null;
        $this->assertIsString($requestId);

        $connection = $this->_objectManager->get(ResourceConnection::class)->getConnection();
        $this->assertSame(
            (string)$user->getId(),
            $connection->fetchOne(
                $connection->select()
                    ->from($connection->getTableName('visus_admin_sso_request'), 'reauth_admin_user_id')
                    ->where('request_id = ?', $requestId)
            )
        );
    }

    public function testStartRefusesUserThatSsoDoesNotManage(): void
    {
        $this->dispatch('backend/visus_sso/reauth/start');

        $location = (string)$this->getResponse()->getHeader('Location')?->getFieldValue();
        $this->assertMatchesRegularExpression('#/visus_sso/reauth/complete/token/([0-9a-f]{32})/#', $location);

        preg_match('#/token/([0-9a-f]{32})/#', $location, $matches);
        $result = $this->_objectManager->get(ReauthResultStore::class)
            ->take($matches[1], (int)$this->_session->getUser()->getId());
        $this->assertNotNull($result);
        $this->assertFalse($result->isVerified);
        $this->assertStringContainsString('does not manage', (string)$result->failureReason);
    }

    public function testCompleteMarksSessionOfVerifiedUser(): void
    {
        $user = $this->loginAs($this->linkedUser);
        $token = $this->saveResult(new ReauthResult((int)$user->getId(), (int)$this->provider->getProviderId(), true));

        $this->dispatch('backend/visus_sso/reauth/complete/token/' . $token);

        $this->assertStringContainsString('Your identity is verified.', $this->getResponse()->getBody());
        $this->assertTrue($this->_objectManager->get(Reauth::class)->isVerified((int)$user->getId()));
    }

    public function testCompleteRefusesResultOfAnotherUser(): void
    {
        $user = $this->loginAs($this->linkedUser);
        $token = $this->saveResult(new ReauthResult((int)$user->getId() + 1, null, true));

        $this->dispatch('backend/visus_sso/reauth/complete/token/' . $token);

        $this->assertStringContainsString('cannot verify your identity', $this->getResponse()->getBody());
        $this->assertFalse($this->_objectManager->get(Reauth::class)->isVerified((int)$user->getId()));
    }

    public function testCompleteRequiresPhishingResistanceOfPhishingResistantSession(): void
    {
        $user = $this->loginAs($this->linkedUser);
        $this->_objectManager->get(SsoSession::class)->start((int)$this->provider->getProviderId(), true);
        $token = $this->saveResult(new ReauthResult((int)$user->getId(), (int)$this->provider->getProviderId(), true));

        $this->dispatch('backend/visus_sso/reauth/complete/token/' . $token);

        $this->assertStringContainsString('phishing-resistant', $this->getResponse()->getBody());
        $this->assertFalse($this->_objectManager->get(Reauth::class)->isVerified((int)$user->getId()));
    }

    public function testUserSaveOfManagedAdminRequiresReauth(): void
    {
        $this->loginAs($this->linkedUser);

        $this->postUserSave('grace');

        $this->assertSessionMessages(
            $this->containsEqual('Verify your identity with your identity provider, and try again.'),
            MessageInterface::TYPE_ERROR
        );
        $this->assertFalse((bool)$this->_objectManager->create(User::class)->loadByUsername('grace')->getId());
    }

    public function testUserSaveOfManagedAdminWorksOnceAfterReauth(): void
    {
        $user = $this->loginAs($this->linkedUser);
        $this->_objectManager->get(Reauth::class)->markVerified();

        $this->postUserSave('grace');

        $this->assertSessionMessages($this->containsEqual('You saved the user.'), MessageInterface::TYPE_SUCCESS);
        $this->assertTrue((bool)$this->_objectManager->create(User::class)->loadByUsername('grace')->getId());
        $this->assertFalse($this->_objectManager->get(Reauth::class)->isVerified((int)$user->getId()));
    }

    public function testDomainSaveOfManagedAdminRequiresReauth(): void
    {
        $this->loginAs($this->linkedUser);

        $this->postDomainSave('grace.example.org');

        $this->assertSessionMessages(
            $this->containsEqual('Verify your identity with your identity provider, and try again.'),
            MessageInterface::TYPE_ERROR
        );
        $this->assertDomainSaved('grace.example.org', false);
    }

    public function testDomainSaveOfManagedAdminWorksAfterReauth(): void
    {
        $user = $this->loginAs($this->linkedUser);
        $this->_objectManager->get(Reauth::class)->markVerified();

        $this->postDomainSave('grace.example.org');

        $this->assertSessionMessages($this->containsEqual('You saved the domain.'), MessageInterface::TYPE_SUCCESS);
        $this->assertDomainSaved('grace.example.org', true);
        $this->assertFalse($this->_objectManager->get(Reauth::class)->isVerified((int)$user->getId()));
    }

    public function testUserEditShowsVerificationButtonToManagedAdmin(): void
    {
        $this->loginAs($this->linkedUser);

        $this->dispatch('backend/admin/user/edit');

        $body = $this->getResponse()->getBody();

        $this->assertStringContainsString('id="' . IdentityVerificationButton::BUTTON_FIELD . '"', $body);
        $this->assertMatchesRegularExpression(
            '/<input(?=[^>]*name="current_password")(?=[^>]*type="hidden")[^>]*>/',
            $body
        );
    }

    /**
     * Post the user form, which creates a new admin user.
     *
     * @param string $username
     */
    private function postUserSave(string $username): void
    {
        $this->getRequest()->setMethod(Http::METHOD_POST)->setPostValue([
            'username' => $username,
            'firstname' => 'Grace',
            'lastname' => 'Hopper',
            'email' => $username . '@example.org',
            'password' => 'newPassword456',
            'password_confirmation' => 'newPassword456',
            'interface_locale' => 'en_US',
            'is_active' => 1,
            'roles' => [1],
            'current_password' => IdentityVerificationButton::PASSWORD_PLACEHOLDER,
        ]);
        $this->dispatch('backend/admin/user/save');
    }

    /**
     * Post the domain form without a password, which creates a domain of the provider.
     *
     * @param string $domain
     */
    private function postDomainSave(string $domain): void
    {
        $this->getRequest()->setMethod(Http::METHOD_POST)->setPostValue([
            'domain' => $domain,
            'provider_id' => $this->provider->getProviderId(),
        ]);
        $this->dispatch('backend/visus_sso/domain/save');
    }

    /**
     * Assert if the domain form saved a domain.
     *
     * @param string $domain
     * @param bool $expected
     */
    private function assertDomainSaved(string $domain, bool $expected): void
    {
        // The repository finds only verified domains, and a saved domain is not verified yet.
        $isSaved = $this->_objectManager->get(DomainResource::class)->getIdByDomain($domain) !== null;

        $this->assertSame($expected, $isSaved);
    }

    /**
     * Keep a result for the completion page.
     *
     * @param ReauthResult $result
     * @return string The token of the result
     */
    private function saveResult(ReauthResult $result): string
    {
        return $this->_objectManager->get(ReauthResultStore::class)->save($result);
    }

    /**
     * Put the admin user in the admin session, as an SSO login does. The module refuses a password login of the user.
     *
     * @param User $user
     */
    private function loginAs(User $user): User
    {
        $this->_session->setUser($user);
        $this->_objectManager->get(SecurityAuthPlugin::class)->afterLogin($this->_auth);

        return $user;
    }
}
