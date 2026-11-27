<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\ApiTokens;

use DateTimeZone;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Integration\Api\UserTokenIssuerInterface;
use Magento\Integration\Api\UserTokenReaderInterface;
use Magento\Integration\Api\UserTokenValidatorInterface;
use Magento\Integration\Model\CustomUserContext;
use Magento\Integration\Model\UserToken\UserTokenParameters;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Test\Fixture\User as UserFixture;
use Visus\AdminSsoLogin\Model\ResourceModel\ApiToken as ApiTokenResource;
use Visus\AdminSsoLogin\Test\Fixture\Identity;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

/**
 * Integration tests of the admin grid of the API tokens of single sign-on accounts, and of its revoke actions.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
#[
    DataFixture(Provider::class, ['code' => 'okta'], 'provider'),
    DataFixture(
        UserFixture::class,
        ['username' => 'ada', 'firstname' => 'Ada', 'email' => 'ada@sso.example.org', 'role_id' => 1],
        'ada'
    ),
    DataFixture(
        UserFixture::class,
        ['username' => 'grace', 'firstname' => 'Grace', 'email' => 'grace@sso.example.org', 'role_id' => 1],
        'grace'
    ),
    DataFixture(
        Identity::class,
        ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$ada.id$', 'email' => '$ada.email$']
    ),
    DataFixture(
        Identity::class,
        ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$grace.id$', 'email' => '$grace.email$']
    ),
]
class ApiTokensTest extends AbstractBackendController
{
    private const string ENABLED = 'admin/visus_sso/api_token_enabled';

    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::api_token_view';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/apitokens/index';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    /**
     * @var int
     */
    private int $adaId;

    /**
     * @var int
     */
    private int $graceId;

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $fixtures = DataFixtureStorageManager::getStorage();
        $this->adaId = (int)$fixtures->get('ada')->getId();
        $this->graceId = (int)$fixtures->get('grace')->getId();
    }

    #[Config(self::ENABLED, 1)]
    public function testIndexRendersGrid(): void
    {
        $this->dispatch($this->uri);

        $body = $this->getResponse()->getBody();
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString('<title>SSO API Tokens', $body);
        $this->assertStringContainsString('visus_admin_sso_api_token_listing', $body);
        $this->assertStringContainsString('apitokens\\/massRevoke', $body);
    }

    #[Config(self::ENABLED, 1)]
    public function testIndexHidesMassRevokeWithoutRevokeResource(): void
    {
        $acl = $this->_objectManager->get(AclBuilder::class)->getAcl();
        $acl->deny($this->_auth->getUser()->getRoles(), 'Visus_AdminSsoLogin::api_token_revoke');

        $this->dispatch($this->uri);

        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString('visus_admin_sso_api_token_listing', $body);
        $this->assertStringNotContainsString('apitokens\\/massRevoke', $body);
    }

    #[Config(self::ENABLED, 1)]
    public function testGridListsUnexpiredTokensWithTheirUser(): void
    {
        $this->issueRecorded($this->adaId);
        $this->_objectManager->get(ApiTokenResource::class)->record(
            $this->graceId,
            null,
            '2020-01-01 00:00:00',
            '2020-01-01 01:00:00',
            null
        );

        $this->getRequest()->setParams(['namespace' => 'visus_admin_sso_api_token_listing']);
        $this->dispatch('backend/mui/index/render');

        // The render embeds the data of the grid in its JSON configuration.
        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString('"totalRecords":1', $body);
        $this->assertStringContainsString('"admin_email":"ada@sso.example.org"', $body);
        $this->assertStringNotContainsString('"admin_username"', $body);
        $this->assertStringNotContainsString('"admin_email":"grace@sso.example.org"', $body);
        $this->assertStringContainsString('apitokens\\/revoke\\/user_id\\/' . $this->adaId, $body);
    }

    #[Config(self::ENABLED, 1)]
    public function testMassRevokeRevokesTokensOfSelectedUsersOnly(): void
    {
        $adaToken = $this->issueRecorded($this->adaId);
        $graceToken = $this->issueRecorded($this->graceId);
        $this->validate($adaToken);

        $this->getRequest()->setMethod(Http::METHOD_POST)->setPostValue([
            'namespace' => 'visus_admin_sso_api_token_listing',
            'selected' => [$this->getTokenId($this->adaId)],
        ]);
        $this->dispatch('backend/visus_sso/apitokens/massRevoke');

        $this->assertSessionMessages($this->containsEqual('You revoked the API tokens of 1 user(s).'));
        $this->assertSame([], $this->_objectManager->get(ApiTokenResource::class)->getActive($this->adaId));
        $this->validate($graceToken);
        $this->expectException(AuthorizationException::class);
        $this->validate($adaToken);
    }

    #[Config(self::ENABLED, 1)]
    public function testRevokeRevokesTokensOfOneUser(): void
    {
        $adaToken = $this->issueRecorded($this->adaId);
        $graceToken = $this->issueRecorded($this->graceId);

        $this->getRequest()->setMethod(Http::METHOD_POST)->setPostValue(['user_id' => $this->graceId]);
        $this->dispatch('backend/visus_sso/apitokens/revoke');

        $this->assertRedirect($this->stringContains('visus_sso/apitokens/index'));
        $this->validate($adaToken);
        $this->expectException(AuthorizationException::class);
        $this->validate($graceToken);
    }

    #[Config(self::ENABLED, 1)]
    public function testRevokeIsDeniedWithoutRevokeResource(): void
    {
        $graceToken = $this->issueRecorded($this->graceId);
        $acl = $this->_objectManager->get(AclBuilder::class)->getAcl();
        $acl->deny($this->_auth->getUser()->getRoles(), 'Visus_AdminSsoLogin::api_token_revoke');

        $this->getRequest()->setMethod(Http::METHOD_POST)->setPostValue(['user_id' => $this->graceId]);
        $this->dispatch('backend/visus_sso/apitokens/revoke');

        $this->assertSame(403, $this->getResponse()->getHttpResponseCode());
        $this->validate($graceToken);
    }

    /**
     * Issue an admin token and record it, as the API Tokens page of the user does.
     *
     * @param int $userId
     */
    private function issueRecorded(int $userId): string
    {
        $token = $this->_objectManager->get(UserTokenIssuerInterface::class)->create(
            new CustomUserContext($userId, UserContextInterface::USER_TYPE_ADMIN),
            $this->_objectManager->create(UserTokenParameters::class)
        );
        $data = $this->_objectManager->get(UserTokenReaderInterface::class)->read($token)->getData();
        $utc = new DateTimeZone('UTC');
        $this->_objectManager->get(ApiTokenResource::class)->record(
            $userId,
            null,
            $data->getIssued()->setTimezone($utc)->format(ApiTokenResource::DATE_FORMAT),
            $data->getExpires()->setTimezone($utc)->format(ApiTokenResource::DATE_FORMAT),
            '203.0.113.9'
        );

        return $token;
    }

    /**
     * Get the ID of the recorded token of a user.
     *
     * @param int $userId
     */
    private function getTokenId(int $userId): int
    {
        $resource = $this->_objectManager->get(ApiTokenResource::class);
        $connection = $resource->getConnection();

        return (int)$connection->fetchOne(
            $connection->select()
                ->from($resource->getMainTable(), 'token_id')
                ->where('admin_user_id = ?', $userId)
        );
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
}
