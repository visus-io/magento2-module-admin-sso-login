<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\ApiToken;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Integration\Api\UserTokenIssuerInterface;
use Magento\Integration\Api\UserTokenReaderInterface;
use Magento\Integration\Api\UserTokenValidatorInterface;
use Magento\Integration\Model\CustomUserContext;
use Magento\Integration\Model\UserToken\UserTokenParameters;
use Magento\Security\Model\Plugin\Auth as SecurityAuthPlugin;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\User;
use Magento\User\Test\Fixture\User as UserFixture;
use Visus\AdminSsoLogin\Api\EventsInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\ApiToken as ApiTokenResource;
use Visus\AdminSsoLogin\Service\ApiToken\TokenIssuer;
use Visus\AdminSsoLogin\Service\Sso\Reauth;
use Visus\AdminSsoLogin\Test\Fixture\Identity;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Integration\Double\EventRecorder;

/**
 * Integration tests of the API tokens that an admin user that single sign-on manages receives after a
 * re-authentication. The tests cover the API Tokens page, its Create and Revoke actions, and the token validators of
 * Magento.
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
class ApiTokenTest extends AbstractBackendController
{
    private const string ENABLED = 'admin/visus_sso/api_token_enabled';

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
        $fixtures = DataFixtureStorageManager::getStorage();
        $this->linkedUser = $this->_objectManager->create(User::class)->load($fixtures->get('user')->getId());
    }

    #[Config(self::ENABLED, 1)]
    public function testCreateIssuesTokenThatTheApiAcceptsAfterReauthentication(): void
    {
        $this->loginAs($this->linkedUser);
        $this->_objectManager->get(Reauth::class)->markVerified();

        $response = $this->dispatchCreate();

        $this->assertArrayHasKey('token', $response, (string)($response['error'] ?? ''));
        $this->validate($response['token']);
        $this->assertCount(
            1,
            $this->_objectManager->get(ApiTokenResource::class)->getActive((int)$this->linkedUser->getId())
        );
    }

    #[Config(self::ENABLED, 1)]
    public function testCreateUsesUpReauthentication(): void
    {
        $this->loginAs($this->linkedUser);
        $this->_objectManager->get(Reauth::class)->markVerified();
        $this->_objectManager->get(TokenIssuer::class)->issue($this->linkedUser);

        $response = $this->dispatchCreate();

        $this->assertArrayNotHasKey('token', $response);
        $this->assertStringContainsString('Verify your identity', (string)$response['error']);
    }

    #[Config(self::ENABLED, 1)]
    public function testCreateRefusesWithoutReauthentication(): void
    {
        $this->loginAs($this->linkedUser);

        $response = $this->dispatchCreate();

        $this->assertArrayNotHasKey('token', $response);
        $this->assertStringContainsString('Verify your identity', (string)$response['error']);
    }

    #[Config(self::ENABLED, 0)]
    public function testCreateRefusesWhenSettingIsOff(): void
    {
        $this->loginAs($this->linkedUser);
        $this->_objectManager->get(Reauth::class)->markVerified();

        $response = $this->dispatchCreate();

        $this->assertStringContainsString('turned off', (string)$response['error']);
        $this->assertTrue($this->_objectManager->get(Reauth::class)->isVerified((int)$this->linkedUser->getId()));
    }

    #[Config(self::ENABLED, 1)]
    public function testCreateRefusesUserThatSsoDoesNotManage(): void
    {
        $response = $this->dispatchCreate();

        $this->assertStringContainsString('does not manage', (string)$response['error']);
    }

    #[Config(self::ENABLED, 1)]
    public function testValidatorRefusesManagedUserTokenThatWasNotIssuedHere(): void
    {
        $token = $this->issueDirectly($this->linkedUser);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('The admin user signs in through single sign-on.');

        $this->validate($token);
    }

    #[Config(self::ENABLED, 1)]
    public function testRevokeMakesTokenInvalid(): void
    {
        $this->loginAs($this->linkedUser);
        $this->_objectManager->get(Reauth::class)->markVerified();
        $token = $this->_objectManager->get(TokenIssuer::class)->issue($this->linkedUser)->token;
        $this->validate($token);

        $this->getRequest()->setMethod(Http::METHOD_POST);
        $this->dispatch('backend/visus_sso/apitoken/revoke');

        $this->assertRedirect($this->stringContains('visus_sso/apitoken/index'));
        $this->assertSame(
            [],
            $this->_objectManager->get(ApiTokenResource::class)->getActive((int)$this->linkedUser->getId())
        );
        $this->expectException(AuthorizationException::class);
        $this->validate($token);
    }

    #[Config(self::ENABLED, 1)]
    public function testIssueAndRevokeDispatchEvents(): void
    {
        $events = new EventRecorder($this->_objectManager->get(EventManager::class));
        $issuer = $this->_objectManager->create(TokenIssuer::class, ['eventManager' => $events]);
        $userId = (int)$this->linkedUser->getId();
        $this->loginAs($this->linkedUser);
        $this->_objectManager->get(Reauth::class)->markVerified();

        $issued = $issuer->issue($this->linkedUser);
        $issuer->revokeAll($this->linkedUser);

        $this->assertSame(
            [EventsInterface::API_TOKEN_ISSUED, EventsInterface::API_TOKEN_REVOKED],
            array_column($events->events, 'name')
        );
        $this->assertSame(
            [
                'admin_user_id' => $userId,
                'provider_id' => (int)DataFixtureStorageManager::getStorage()->get('provider')->getProviderId(),
                'expires_at' => $issued->expiresAt,
            ],
            $events->getOne(EventsInterface::API_TOKEN_ISSUED)
        );
        $this->assertSame(['admin_user_id' => $userId], $events->getOne(EventsInterface::API_TOKEN_REVOKED));
    }

    #[Config(self::ENABLED, 1)]
    public function testIndexOffersCreateToManagedUser(): void
    {
        $this->loginAs($this->linkedUser);

        $this->dispatch('backend/visus_sso/apitoken/index');

        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString('data-role="create"', $body);
        $this->assertStringContainsString('Visus_AdminSsoLogin\\/js\\/api-token', $body);
    }

    #[Config(self::ENABLED, 1)]
    public function testAccountPageLinksManagedUserToApiTokens(): void
    {
        $this->loginAs($this->linkedUser);

        $this->dispatch('backend/admin/system_account/index');

        $this->assertStringContainsString('visus_sso/apitoken/index', $this->getResponse()->getBody());
    }

    /**
     * Post to the Create action, and decode its JSON.
     *
     * @return array<string,mixed>
     */
    private function dispatchCreate(): array
    {
        $this->getRequest()->setMethod(Http::METHOD_POST);
        $this->dispatch('backend/visus_sso/apitoken/create');

        return $this->_objectManager->get(Json::class)->unserialize($this->getResponse()->getBody());
    }

    /**
     * Read and validate a token as the REST API does.
     *
     * @param string $token
     * @throws AuthorizationException When a validator refuses the token
     */
    private function validate(string $token): void
    {
        $userToken = $this->_objectManager->get(UserTokenReaderInterface::class)->read($token);
        $this->_objectManager->get(UserTokenValidatorInterface::class)->validate($userToken);
    }

    /**
     * Issue an admin token without this module, as a token from before SSO managed the user.
     *
     * @param User $user
     */
    private function issueDirectly(User $user): string
    {
        return $this->_objectManager->get(UserTokenIssuerInterface::class)->create(
            new CustomUserContext(
                (int)$user->getId(),
                UserContextInterface::USER_TYPE_ADMIN
            ),
            $this->_objectManager->create(UserTokenParameters::class)
        );
    }

    /**
     * Log in as an admin user, in the session of the test.
     *
     * @param User $user
     */
    private function loginAs(User $user): void
    {
        $this->_session->setUser($user);
        $this->_objectManager->get(SecurityAuthPlugin::class)->afterLogin($this->_auth);
    }
}
