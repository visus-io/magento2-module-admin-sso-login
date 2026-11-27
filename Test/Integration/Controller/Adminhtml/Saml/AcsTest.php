<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Saml;

use DOMDocument;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Backend\Model\Session\AdminConfig;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractController;
use Magento\TwoFactorAuth\Api\TfaSessionInterface;
use Magento\User\Model\User;
use Magento\User\Test\Fixture\User as UserFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\EventsInterface;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Controller\Adminhtml\Saml\Acs;
use Visus\AdminSsoLogin\Model\Source\AdminRole;
use Visus\AdminSsoLogin\Saml\Encryption\BlockEncryptionAlgorithm;
use Visus\AdminSsoLogin\Saml\Encryption\KeyTransportAlgorithm;
use Visus\AdminSsoLogin\Saml\XmlLoader;
use Visus\AdminSsoLogin\Service\Provider\ResolvedAttributes;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;
use Visus\AdminSsoLogin\Service\Sso\AssertionConsumer;
use Visus\AdminSsoLogin\Service\Sso\AuthnRequestBuilder;
use Visus\AdminSsoLogin\Service\Sso\LoginException;
use Visus\AdminSsoLogin\Service\Sso\LoginLogger;
use Visus\AdminSsoLogin\Service\Sso\PhishingResistance;
use Visus\AdminSsoLogin\Service\Sso\ProviderTester;
use Visus\AdminSsoLogin\Service\Sso\Reauthenticator;
use Visus\AdminSsoLogin\Service\Sso\ReauthResult;
use Visus\AdminSsoLogin\Service\Sso\ReauthResultStore;
use Visus\AdminSsoLogin\Service\Sso\RequestCookie;
use Visus\AdminSsoLogin\Service\Sso\RequestPurpose;
use Visus\AdminSsoLogin\Service\Sso\ResponseProcessor;
use Visus\AdminSsoLogin\Service\Sso\SessionCookieGuard;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;
use Visus\AdminSsoLogin\Service\Sso\TestResult;
use Visus\AdminSsoLogin\Service\Sso\TestResultStore;
use Visus\AdminSsoLogin\Service\Sso\UserResolver;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Identity;
use Visus\AdminSsoLogin\Test\Fixture\KeyPair;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;
use Visus\AdminSsoLogin\Test\Fixture\SamlEncryptor;
use Visus\AdminSsoLogin\Test\Fixture\SamlResponseBuilder;
use Visus\AdminSsoLogin\Test\Fixture\SamlSigner;
use Visus\AdminSsoLogin\Test\Integration\Double\EventRecorder;

/**
 * Integration tests of the SSO login: the Saml Login and Acs controllers.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
#[
    DataFixture(Provider::class, self::PROVIDER, 'provider'),
    DataFixture(Domain::class, self::DOMAIN),
]
class AcsTest extends AbstractController
{
    private const string LOGIN_URI = 'backend/visus_sso/saml/login/code/okta';
    private const string ACS_URI = 'backend/visus_sso/saml/acs/code/okta';

    /**
     * The provider, which provisions users. Its IdP certificate is new for each test, so setUp() sets it.
     */
    private const array PROVIDER = [
        'code' => 'okta',
        'idp_entity_id' => SamlResponseBuilder::IDP_ENTITY_ID,
        'auto_provision' => true,
        'default_role_id' => 1,
        'settings' => [
            'attribute_mapping' => [
                'email' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress',
                'firstname' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname',
                'lastname' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname',
            ],
        ],
    ];

    /**
     * The domain of the users of the responses.
     */
    private const array DOMAIN = ['provider_id' => '$provider.provider_id$', 'domain' => 'example.com'];

    /**
     * The admin user of the responses. A test that adds fixtures repeats those of the class, which it replaces.
     */
    private const array USER = [
        'username' => 'ada',
        'firstname' => 'Ada',
        'lastname' => 'Lovelace',
        'email' => SamlResponseBuilder::NAME_ID,
        'role_id' => 1,
    ];

    /**
     * @var string
     */
    private string $idpKey;

    /**
     * @var ProviderInterface
     */
    private ProviderInterface $provider;

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        unset($_COOKIE[RequestCookie::NAME]);

        [$this->idpKey, $certificate] = SamlSigner::createKeyPair();
        $this->provider = $this->_objectManager->get(ProviderRepositoryInterface::class)->save(
            DataFixtureStorageManager::getStorage()->get('provider')->setIdpX509Cert($certificate)
        );
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function tearDown(): void
    {
        $this->_objectManager->get(AuthSession::class)->processLogout();
        unset($_COOKIE[RequestCookie::NAME]);
        $this->_objectManager->removeSharedInstance(SessionCookieGuard::class);
        $this->_objectManager->removeSharedInstance(ProviderTester::class);
        $this->_objectManager->removeSharedInstance(UserResolver::class);
        $this->_objectManager->removeSharedInstance(AssertionConsumer::class);
        $this->_objectManager->removeSharedInstance(Reauthenticator::class);
        parent::tearDown();
    }

    public function testLoginRedirectsToIdentityProviderWithRequest(): void
    {
        $this->dispatch(self::LOGIN_URI);

        $location = (string)$this->getResponse()->getHeader('Location')?->getFieldValue();
        $this->assertStringStartsWith('https://okta.example.com/sso?SAMLRequest=', $location);

        parse_str((string)parse_url($location, PHP_URL_QUERY), $query);
        $document = new DOMDocument();
        $this->assertTrue($document->loadXML((string)gzinflate(base64_decode($query['SAMLRequest']))));
        $this->assertSame(
            $this->_objectManager->get(Endpoints::class)->getAcsUrl($this->provider),
            $document->documentElement->getAttribute('AssertionConsumerServiceURL')
        );
        $requestId = $document->documentElement->getAttribute('ID');

        $this->assertStringStartsWith('_', $requestId);
        $this->assertSame($requestId, $_COOKIE[RequestCookie::NAME] ?? null);

        $connection = $this->_objectManager->get(ResourceConnection::class)->getConnection();
        $this->assertSame(
            (string)$this->provider->getProviderId(),
            $connection->fetchOne(
                $connection->select()
                    ->from($connection->getTableName('visus_admin_sso_request'), 'provider_id')
                    ->where('request_id = ?', $requestId)
            )
        );
    }

    public function testAcsProvisionsAndLogsInUser(): void
    {
        $requestId = $this->startLogin();

        $this->postResponse($this->createSignedResponse($requestId));

        $this->assertSame(303, $this->getResponse()->getHttpResponseCode());

        $session = $this->_objectManager->get(AuthSession::class);
        $this->assertTrue($session->isLoggedIn());

        /** @var User $user */
        $user = $session->getUser();
        $this->assertSame(SamlResponseBuilder::NAME_ID, $user->getEmail());
        $this->assertSame('Ada', $user->getFirstName());
        $this->assertSame(1, (int)$user->getRole()->getId());

        $this->assertSame(
            (int)$this->provider->getProviderId(),
            $this->_objectManager->get(SsoSession::class)->getProviderId()
        );

        // The role of a new user asks for an ACL reload, which saves the session user on the next admin page.
        $this->assertSame(1, (int)$user->getReloadAclFlag());
        $session->refreshAcl();
        $this->assertSame(0, (int)$user->getReloadAclFlag());

        // A password login at the IdP is not phishing-resistant, so the 2FA of Magento still applies.
        $this->assertFalse($this->_objectManager->get(SsoSession::class)->isPhishingResistant());
        $this->assertFalse($this->_objectManager->get(TfaSessionInterface::class)->isGranted());
        $this->assertArrayNotHasKey(RequestCookie::NAME, $_COOKIE);

        $this->assertSame(
            [
                'status' => 'success',
                'failure_reason' => null,
                'admin_user_id' => (string)$user->getId(),
                'is_test' => '0',
            ],
            $this->getLastLog()
        );

        $session->processLogout();
        $this->assertNull($this->_objectManager->get(SsoSession::class)->getProviderId());
    }

    /**
     * @param array<string,mixed> $values The values of the response
     * @param bool $expected True if the login skips the 2FA of Magento
     */
    #[DataProvider('authenticationMethodProvider')]
    public function testAcsGrantsTwoFactorOnlyToPhishingResistantLogin(array $values, bool $expected): void
    {
        $requestId = $this->startLogin();

        $this->postResponse($this->createSignedResponse($requestId, null, $values));

        $this->assertTrue($this->_objectManager->get(AuthSession::class)->isLoggedIn());
        $this->assertSame($expected, $this->_objectManager->get(SsoSession::class)->isPhishingResistant());
        $this->assertSame($expected, $this->_objectManager->get(TfaSessionInterface::class)->isGranted());
    }

    /**
     * @return array<string,array{array<string,mixed>,bool}>
     */
    public static function authenticationMethodProvider(): array
    {
        $attributes = [
            'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress' => [SamlResponseBuilder::NAME_ID],
            'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname' => ['Ada'],
            'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname' => ['Lovelace'],
        ];

        return [
            'security key' => [['attributes' => $attributes + ['amr' => ['pwd', 'pop', 'mfa']]], true],
            'push' => [['attributes' => $attributes + ['amr' => ['pwd', 'swk', 'mfa']]], false],
            // Only the AMR claims count, so a group named like a method does not skip the 2FA of Magento.
            'group named like a method' => [['attributes' => $attributes + ['groups' => ['sc', 'fido']]], false],
            'uri of an unknown namespace' => [
                ['attributes' => $attributes + ['amr' => ['https://idp.example/fido']]],
                false,
            ],
            'smartcard pki context' => [
                ['authn_context_class' => 'urn:oasis:names:tc:SAML:2.0:ac:classes:SmartcardPKI'],
                true,
            ],
        ];
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(UserFixture::class, ['lastname' => 'Existing'] + self::USER, 'user'),
    ]
    public function testAcsLinksExistingUserByEmail(): void
    {
        $existing = DataFixtureStorageManager::getStorage()->get('user');
        $requestId = $this->startLogin();

        $this->postResponse($this->createSignedResponse($requestId));

        $this->assertSame(
            (int)$existing->getId(),
            (int)$this->_objectManager->get(AuthSession::class)->getUser()?->getId()
        );
        $this->assertFalse($this->hasPassword((int)$existing->getId(), Bootstrap::ADMIN_PASSWORD));
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(UserFixture::class, self::USER, 'user'),
        DataFixture(Identity::class, ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$']),
    ]
    public function testAcsKeepsPasswordWhenLinkedUserGetsNewNameId(): void
    {
        $user = DataFixtureStorageManager::getStorage()->get('user');
        $events = $this->recordEvents();
        $requestId = $this->startLogin();

        $this->postResponse($this->createSignedResponse($requestId));

        $this->assertSame(
            (int)$user->getId(),
            (int)$this->_objectManager->get(AuthSession::class)->getUser()?->getId()
        );
        $this->assertFalse($events->getOne(EventsInterface::USER_RESOLVE_AFTER)['is_linked']);
        $this->assertTrue($this->hasPassword((int)$user->getId(), Bootstrap::ADMIN_PASSWORD));
    }

    /**
     * @param string $email The email address of the login
     * @param string $taken The username of another admin user, whose email address is different
     */
    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(UserFixture::class, ['email' => 'renamed@example.com'] + self::USER, 'user'),
    ]
    #[DataProvider('takenUsernameProvider')]
    public function testAcsProvisionsUserWithRandomUsernameWhenUsernameIsTaken(string $email, string $taken): void
    {
        $existing = DataFixtureStorageManager::getStorage()->get('user');
        $resource = $this->_objectManager->get(ResourceConnection::class);
        $resource->getConnection()->update(
            $resource->getTableName('admin_user'),
            ['username' => $taken],
            ['user_id = ?' => (int)$existing->getId()]
        );
        $requestId = $this->startLogin();

        $this->postResponse($this->createSignedResponse($requestId, null, [
            'name_id' => $email,
            'attributes' => [
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress' => [$email],
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname' => ['Ada'],
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname' => ['Lovelace'],
            ],
        ]));

        /** @var User|null $user */
        $user = $this->_objectManager->get(AuthSession::class)->getUser();
        $this->assertNotNull($user);
        $this->assertNotSame((int)$existing->getId(), (int)$user->getId());
        $this->assertSame($email, $user->getEmail());
        $this->assertMatchesRegularExpression('/^SSO_[0-9a-f]{32}$/', $user->getUserName());
        $this->assertNotSame(strtolower($taken), strtolower($user->getUserName()));
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function takenUsernameProvider(): array
    {
        $longEmail = str_repeat('a', 29) . '@example.com';

        return [
            'email as username' => [SamlResponseBuilder::NAME_ID, SamlResponseBuilder::NAME_ID],
            'email in other case' => [SamlResponseBuilder::NAME_ID, strtoupper(SamlResponseBuilder::NAME_ID)],
            'hash of long email' => [$longEmail, 'SSO_' . substr(hash('sha256', $longEmail), 0, 32)],
        ];
    }

    public function testAcsRefusesResponseWithInvalidSignature(): void
    {
        $requestId = $this->startLogin();
        [$otherKey] = SamlSigner::createKeyPair();

        $this->postResponse($this->createSignedResponse($requestId, $otherKey));

        $this->assertLoginFailed('The signature of the assertion is not valid');
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(ServiceProviderKey::class, as: 'key'),
    ]
    #[DataProvider('encryptionProvider')]
    public function testAcsLogsInWithEncryptedAssertion(BlockEncryptionAlgorithm $algorithm, bool $isKeyInData): void
    {
        $certificate = $this->requireEncryption();
        $requestId = $this->startLogin();

        $this->postResponse(
            $this->createEncryptedResponse($requestId, $certificate, $algorithm, isKeyInData: $isKeyInData)
        );

        $session = $this->_objectManager->get(AuthSession::class);
        $this->assertTrue($session->isLoggedIn());
        $this->assertSame(SamlResponseBuilder::NAME_ID, $session->getUser()?->getEmail());
        $this->assertSame('success', $this->getLastLog()['status']);
    }

    /**
     * @return array<string,array{BlockEncryptionAlgorithm,bool}>
     */
    public static function encryptionProvider(): array
    {
        return [
            'AES-256-GCM, key in the encrypted data' => [BlockEncryptionAlgorithm::Aes256Gcm, true],
            'AES-128-CBC, key next to the encrypted data' => [BlockEncryptionAlgorithm::Aes128Cbc, false],
        ];
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(ServiceProviderKey::class, as: 'key'),
    ]
    public function testAcsRefusesUnencryptedAssertionWhenProviderRequiresEncryption(): void
    {
        $this->requireEncryption();
        $requestId = $this->startLogin();

        $this->postResponse($this->createSignedResponse($requestId));

        $this->assertLoginFailed('The assertion is not encrypted.');
    }

    /**
     * @param KeyTransportAlgorithm $transport
     * @param bool $isTampered
     * @param bool $isForOtherKey
     * @param string $reason
     */
    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(ServiceProviderKey::class, as: 'key'),
    ]
    #[DataProvider('undecryptableProvider')]
    public function testAcsRefusesAssertionThatDoesNotDecrypt(
        KeyTransportAlgorithm $transport,
        bool $isTampered,
        bool $isForOtherKey,
        string $reason
    ): void {
        $certificate = $this->requireEncryption();
        if ($isForOtherKey) {
            [$certificate] = KeyPair::create('other-sp.example.com');
        }

        $requestId = $this->startLogin();

        $this->postResponse($this->createEncryptedResponse(
            $requestId,
            $certificate,
            BlockEncryptionAlgorithm::Aes256Cbc,
            $transport,
            isTampered: $isTampered
        ));

        $this->assertLoginFailed($reason);
    }

    /**
     * @return array<string,array{KeyTransportAlgorithm,bool,bool,string}>
     */
    public static function undecryptableProvider(): array
    {
        $failure = 'No active service provider key decrypts the element, or its content is not valid.';

        return [
            'RSA PKCS #1 v1.5' => [KeyTransportAlgorithm::Rsa15, false, false, 'key transport algorithm'],
            'changed ciphertext' => [KeyTransportAlgorithm::RsaOaepMgf1p, true, false, $failure],
            'key of another service provider' => [KeyTransportAlgorithm::RsaOaepMgf1p, false, true, $failure],
        ];
    }

    public function testFailedLoginKeepsBrowserSession(): void
    {
        $counter = $this->countBrowserSessionKeeps();
        $requestId = $this->startLogin();
        [$otherKey] = SamlSigner::createKeyPair();

        $this->postResponse($this->createSignedResponse($requestId, $otherKey));

        $this->assertSame(1, $counter->count);
    }

    public function testSuccessfulLoginSendsNewSession(): void
    {
        $counter = $this->countBrowserSessionKeeps();
        $requestId = $this->startLogin();

        $this->postResponse($this->createSignedResponse($requestId));

        $this->assertTrue($this->_objectManager->get(AuthSession::class)->isLoggedIn());
        $this->assertSame(0, $counter->count);
        $this->assertStringNotContainsString(
            Acs::ERROR_PARAM,
            (string)$this->getResponse()->getHeader('Location')?->getFieldValue()
        );
    }

    public function testAcsRefusesResponseWithoutRequestCookie(): void
    {
        $requestId = $this->startLogin();
        unset($_COOKIE[RequestCookie::NAME]);

        $this->postResponse($this->createSignedResponse($requestId));

        $this->assertLoginFailed('did not start');
    }

    public function testAcsRefusesSecondUseOfResponse(): void
    {
        $requestId = $this->startLogin();
        $response = $this->createSignedResponse($requestId);
        $this->postResponse($response);
        $this->assertTrue($this->_objectManager->get(AuthSession::class)->isLoggedIn());

        $this->_objectManager->get(AuthSession::class)->processLogout();

        // A second dispatch in the same test does not reach the action, so the replay goes to the consumer.
        try {
            $this->_objectManager->get(AssertionConsumer::class)->consume('okta', base64_encode($response), $requestId);
            $this->fail('The second use of the response is accepted.');
        } catch (LoginException $exception) {
            $this->assertStringContainsString('unknown, expired or already answered', $exception->getMessage());
        }

        $this->assertFalse($this->_objectManager->get(AuthSession::class)->isLoggedIn());
        $this->assertSame('failure', $this->getLastLog()['status']);
    }

    public function testAcsRefusesInactiveProvider(): void
    {
        $requestId = $this->startLogin();
        $this->provider->setIsActive(false);
        $this->_objectManager->get(ProviderRepositoryInterface::class)->save($this->provider);

        $this->postResponse($this->createSignedResponse($requestId));

        $this->assertLoginFailed('inactive');
    }

    public function testAcsRefusesUserOfOtherDomain(): void
    {
        $requestId = $this->startLogin();

        $this->postResponse($this->createSignedResponse($requestId, null, [
            'name_id' => 'eve@other.test',
            'attributes' => [
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress' => ['eve@other.test'],
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname' => ['Eve'],
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname' => ['Attacker'],
            ],
        ]));

        $this->assertLoginFailed('does not belong to the identity provider');
    }

    public function testAcsTestShowsResultWithoutLogin(): void
    {
        $testerId = $this->getTesterId();
        $requestId = $this->startLogin($testerId);

        $this->postResponse($this->createSignedResponse($requestId));

        $this->assertSame(303, $this->getResponse()->getHttpResponseCode());

        $location = (string)$this->getResponse()->getHeader('Location')?->getFieldValue();
        $this->assertMatchesRegularExpression('#/visus_sso/provider/testResult/token/([0-9a-f]{32})/#', $location);
        $this->assertStringNotContainsString('/key/', $location);
        $this->assertFalse($this->_objectManager->get(AuthSession::class)->isLoggedIn());
        $this->assertArrayNotHasKey(RequestCookie::NAME, $_COOKIE);
        $this->assertFalse(
            (bool)$this->_objectManager->create(User::class)->loadByUsername(SamlResponseBuilder::NAME_ID)->getId()
        );
        $this->assertSame(
            ['status' => 'success', 'failure_reason' => null, 'admin_user_id' => null, 'is_test' => '1'],
            $this->getLastLog()
        );

        preg_match('#/token/([0-9a-f]{32})/#', $location, $matches);
        $store = $this->_objectManager->get(TestResultStore::class);
        $this->assertNull($store->take($matches[1], $testerId + 1));

        $result = $store->take($matches[1], $testerId);
        $this->assertNotNull($result);
        $this->assertTrue($result['success']);
        $this->assertTrue($result['verified']);
        $this->assertSame(SamlResponseBuilder::NAME_ID, $result['name_id']['value']);
        $this->assertSame('Ada', $result['mapped']['user_fields']['firstname']);
        $this->assertNull($result['mapped']['amr_attribute']);
        $this->assertSame([], $result['mapped']['amr_values']);
        $this->assertFalse($result['phishing_resistant']);
        $this->assertSame('create', $result['user_match']['outcome']);
        $this->assertSame(1, $result['user_match']['role_id']);
        $this->assertStringContainsString('<saml:Assertion', (string)$result['raw_xml']);
        $this->assertNull($store->take($matches[1], $testerId));
    }

    public function testAcsTestWorksForInactiveProvider(): void
    {
        $this->provider->setIsActive(false);
        $this->_objectManager->get(ProviderRepositoryInterface::class)->save($this->provider);
        $testerId = $this->getTesterId();
        $requestId = $this->startLogin($testerId);

        $this->postResponse($this->createSignedResponse($requestId));

        $this->assertTrue($this->takeTestResult($testerId)['success']);
    }

    public function testAcsTestReportsPhishingResistantMethod(): void
    {
        $testerId = $this->getTesterId();
        $requestId = $this->startLogin($testerId);
        $attributes = self::authenticationMethodProvider()['security key'][0];

        $this->postResponse($this->createSignedResponse($requestId, null, $attributes));

        $result = $this->takeTestResult($testerId);
        $this->assertTrue($result['phishing_resistant']);
        $this->assertSame('amr', $result['mapped']['amr_attribute']);
        $this->assertSame(['pwd', 'pop', 'mfa'], $result['mapped']['amr_values']);
    }

    public function testAcsTestReportsUnverifiedDataOfInvalidResponse(): void
    {
        $testerId = $this->getTesterId();
        $requestId = $this->startLogin($testerId);
        [$otherKey] = SamlSigner::createKeyPair();

        $this->postResponse($this->createSignedResponse($requestId, $otherKey));

        $result = $this->takeTestResult($testerId);
        $this->assertFalse($result['success']);
        $this->assertFalse($result['verified']);
        $this->assertStringContainsString('The signature of the assertion is not valid', $result['failure_reason']);
        $this->assertSame(SamlResponseBuilder::NAME_ID, $result['name_id']['value']);
        $this->assertNotEmpty($result['attributes']);
        $this->assertNull($result['mapped']);
        $this->assertNull($result['phishing_resistant']);
        $this->assertNull($result['user_match']);
        $this->assertSame('failure', $this->getLastLog()['status']);
        $this->assertSame('1', $this->getLastLog()['is_test']);
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(UserFixture::class, ['lastname' => 'Existing', 'is_active' => 0] + self::USER),
    ]
    public function testAcsTestReportsUserThatLoginWouldRefuse(): void
    {
        $testerId = $this->getTesterId();
        $requestId = $this->startLogin($testerId);

        $this->postResponse($this->createSignedResponse($requestId));

        $result = $this->takeTestResult($testerId);
        $this->assertFalse($result['success']);
        $this->assertTrue($result['verified']);
        $this->assertSame('refused', $result['user_match']['outcome']);
        $this->assertSame('ada', $result['user_match']['username']);
        $this->assertStringContainsString('inactive', $result['failure_reason']);
        $this->assertFalse($this->_objectManager->get(AuthSession::class)->isLoggedIn());
    }

    public function testAcsTestReportsUnexpectedError(): void
    {
        $testerId = $this->getTesterId();
        $requestId = $this->startLogin($testerId);
        $om = $this->_objectManager;
        $this->_objectManager->addSharedInstance(
            new readonly class (
                $om->get(ResponseProcessor::class),
                $om->get(UserResolver::class),
                $om->get(LoginLogger::class),
                $om->get(XmlLoader::class),
                $om->get(AdminRole::class),
                $om->get(PhishingResistance::class)
            ) extends ProviderTester {
                #[\Override]
                public function test(string $code, string $samlResponse, string $requestId, int $testerId): TestResult
                {
                    throw new \RuntimeException('Unexpected.');
                }
            },
            ProviderTester::class
        );

        $this->postResponse($this->createSignedResponse($requestId));

        $this->assertSame(303, $this->getResponse()->getHttpResponseCode());

        $result = $this->takeTestResult($testerId);
        $this->assertSame('The test failed. See the system log.', $result['failure_reason']);
    }

    public function testTestRequestCannotLogIn(): void
    {
        $requestId = $this->startLogin($this->getTesterId());

        try {
            $this->_objectManager->get(AssertionConsumer::class)->consume(
                'okta',
                base64_encode($this->createSignedResponse($requestId)),
                $requestId
            );
            $this->fail('The response to a test request logs in.');
        } catch (LoginException $exception) {
            $this->assertStringContainsString('test of the provider', $exception->getMessage());
        }

        $this->assertFalse($this->_objectManager->get(AuthSession::class)->isLoggedIn());
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(UserFixture::class, self::USER, 'user'),
    ]
    public function testAcsReauthVerifiesLinkedUserWithoutLogin(): void
    {
        $userId = (int)DataFixtureStorageManager::getStorage()->get('user')->getId();
        $requestId = $this->startReauth($userId);

        $this->postResponse($this->createSignedResponse($requestId));

        $this->assertSame(303, $this->getResponse()->getHttpResponseCode());

        $location = (string)$this->getResponse()->getHeader('Location')?->getFieldValue();
        $this->assertMatchesRegularExpression('#/visus_sso/reauth/complete/token/[0-9a-f]{32}/#', $location);
        $this->assertStringNotContainsString('/key/', $location);
        $this->assertFalse($this->_objectManager->get(AuthSession::class)->isLoggedIn());
        $this->assertArrayNotHasKey(RequestCookie::NAME, $_COOKIE);

        $result = $this->takeReauthResult($userId);
        $this->assertTrue($result->isVerified);
        $this->assertSame((int)$this->provider->getProviderId(), $result->providerId);
        $this->assertNull($result->failureReason);
        $this->assertSame(
            ['status' => 'success', 'admin_user_id' => (string)$userId, 'is_test' => '0', 'is_reauth' => '1'],
            $this->getLastReauthLog()
        );
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(UserFixture::class, self::USER, 'user'),
    ]
    public function testAcsReauthRefusesStaleAuthentication(): void
    {
        $userId = (int)DataFixtureStorageManager::getStorage()->get('user')->getId();
        $requestId = $this->startReauth($userId);

        $this->postResponse($this->createSignedResponse($requestId, null, ['authn_instant' => '-1 hour']));

        $result = $this->takeReauthResult($userId);
        $this->assertFalse($result->isVerified);
        $this->assertStringContainsString('not recent', (string)$result->failureReason);
        $this->assertSame('failure', $this->getLastReauthLog()['status']);
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(UserFixture::class, self::USER, 'user'),
        DataFixture(UserFixture::class, ['username' => 'grace', 'email' => 'grace@example.com'] + self::USER, 'other'),
    ]
    public function testAcsReauthRefusesAnotherUser(): void
    {
        $otherId = (int)DataFixtureStorageManager::getStorage()->get('other')->getId();
        $requestId = $this->startReauth($otherId);

        $this->postResponse($this->createSignedResponse($requestId));

        $result = $this->takeReauthResult($otherId);
        $this->assertFalse($result->isVerified);
        $this->assertStringContainsString('another user', (string)$result->failureReason);
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(UserFixture::class, ['is_active' => 0] + self::USER, 'user'),
    ]
    public function testAcsReauthRefusesInactiveUser(): void
    {
        $userId = (int)DataFixtureStorageManager::getStorage()->get('user')->getId();
        $requestId = $this->startReauth($userId);

        $this->postResponse($this->createSignedResponse($requestId));

        $result = $this->takeReauthResult($userId);
        $this->assertFalse($result->isVerified);
        $this->assertStringContainsString('inactive', (string)$result->failureReason);
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(UserFixture::class, self::USER, 'user'),
    ]
    public function testReauthRequestCannotLogIn(): void
    {
        $requestId = $this->startReauth((int)DataFixtureStorageManager::getStorage()->get('user')->getId());

        try {
            $this->_objectManager->get(AssertionConsumer::class)->consume(
                'okta',
                base64_encode($this->createSignedResponse($requestId)),
                $requestId
            );
            $this->fail('The response to a re-authentication request logs in.');
        } catch (LoginException $exception) {
            $this->assertStringContainsString('a re-authentication', $exception->getMessage());
        }

        $this->assertFalse($this->_objectManager->get(AuthSession::class)->isLoggedIn());
    }

    public function testAcsDispatchesEventsOfLoginThatProvisionsUser(): void
    {
        $events = $this->recordEvents();
        $requestId = $this->startLogin();

        $this->postResponse($this->createSignedResponse($requestId));

        $userId = (int)$this->_objectManager->get(AuthSession::class)->getUser()?->getId();
        $providerId = (int)$this->provider->getProviderId();
        $this->assertSame(
            [EventsInterface::USER_RESOLVE_AFTER, EventsInterface::LOGIN_SUCCESS],
            array_column($events->events, 'name')
        );

        $resolved = $events->getOne(EventsInterface::USER_RESOLVE_AFTER);
        $this->assertSame($userId, (int)$resolved['user']->getId());
        $this->assertSame($userId, $resolved['identity']->getAdminUserId());
        $this->assertSame($providerId, $resolved['identity']->getProviderId());
        $this->assertSame($providerId, $resolved['provider']->getProviderId());
        $this->assertInstanceOf(ResolvedAttributes::class, $resolved['attributes']);
        $this->assertTrue($resolved['is_new']);
        $this->assertFalse($resolved['is_role_changed']);
        $this->assertFalse($resolved['is_linked']);

        $login = $events->getOne(EventsInterface::LOGIN_SUCCESS);
        $this->assertSame($userId, (int)$login['user']->getId());
        $this->assertSame($providerId, $login['provider']->getProviderId());
        $this->assertSame(SamlResponseBuilder::NAME_ID, $login['name_id']);
        $this->assertSame(SamlResponseBuilder::NAME_ID, $login['email']);
        $this->assertSame('Ada', $login['attributes']->userFields['firstname']);
        $this->assertFalse($login['is_phishing_resistant']);
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(UserFixture::class, self::USER, 'user'),
    ]
    public function testAcsDispatchesResolveEventOfExistingUser(): void
    {
        $events = $this->recordEvents();
        $requestId = $this->startLogin();

        $this->postResponse($this->createSignedResponse($requestId));

        $resolved = $events->getOne(EventsInterface::USER_RESOLVE_AFTER);
        $this->assertSame(
            (int)DataFixtureStorageManager::getStorage()->get('user')->getId(),
            (int)$resolved['user']->getId()
        );
        $this->assertFalse($resolved['is_new']);
        $this->assertTrue($resolved['is_linked']);
    }

    public function testAcsDispatchesFailureEventOfInvalidResponse(): void
    {
        $events = $this->recordEvents();
        $requestId = $this->startLogin();
        [$otherKey] = SamlSigner::createKeyPair();

        $this->postResponse($this->createSignedResponse($requestId, $otherKey));

        $this->assertSame([EventsInterface::LOGIN_FAILURE], array_column($events->events, 'name'));
        $failure = $events->getOne(EventsInterface::LOGIN_FAILURE);
        $this->assertSame($this->provider->getProviderId(), $failure['provider']->getProviderId());
        $this->assertNull($failure['email']);
        $this->assertNull($failure['admin_user_id']);
        $this->assertStringContainsString('The signature of the assertion is not valid', $failure['reason']);
    }

    public function testAcsDispatchesFailureEventWithoutProviderForUnknownCode(): void
    {
        $events = $this->recordEvents();
        $requestId = $this->startLogin();

        try {
            $this->_objectManager->get(AssertionConsumer::class)->consume(
                'unknown',
                base64_encode($this->createSignedResponse($requestId)),
                $requestId
            );
            $this->fail('A response for an unknown provider is accepted.');
        } catch (LoginException $exception) {
            $failure = $events->getOne(EventsInterface::LOGIN_FAILURE);
            $this->assertNull($failure['provider']);
            $this->assertNull($failure['name_id']);
            $this->assertNull($failure['admin_user_id']);
            $this->assertSame($exception->getMessage(), $failure['reason']);
        }
    }

    public function testAcsDispatchesFailureEventOfRefusedUser(): void
    {
        $events = $this->recordEvents();
        $requestId = $this->startLogin();

        $this->postResponse($this->createSignedResponse($requestId, null, [
            'name_id' => 'eve@other.test',
            'attributes' => [
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress' => ['eve@other.test'],
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname' => ['Eve'],
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname' => ['Attacker'],
            ],
        ]));

        $this->assertSame([EventsInterface::LOGIN_FAILURE], array_column($events->events, 'name'));
        $failure = $events->getOne(EventsInterface::LOGIN_FAILURE);
        $this->assertSame($this->provider->getProviderId(), $failure['provider']->getProviderId());
        $this->assertSame('eve@other.test', $failure['name_id']);
        $this->assertSame('eve@other.test', $failure['email']);
        $this->assertNull($failure['admin_user_id']);
        $this->assertStringContainsString('does not belong to the identity provider', $failure['reason']);
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(UserFixture::class, self::USER, 'user'),
    ]
    public function testAcsReauthDispatchesReauthEventOnly(): void
    {
        $events = $this->recordEvents();
        $userId = (int)DataFixtureStorageManager::getStorage()->get('user')->getId();
        $requestId = $this->startReauth($userId);

        $this->postResponse($this->createSignedResponse($requestId));

        $this->assertSame([EventsInterface::REAUTH_AFTER], array_column($events->events, 'name'));
        $reauth = $events->getOne(EventsInterface::REAUTH_AFTER);
        $this->assertTrue($reauth['result']->isVerified);
        $this->assertSame($userId, $reauth['admin_user_id']);
        $this->assertSame($this->provider->getProviderId(), $reauth['provider_id']);
    }

    #[
        DataFixture(Provider::class, self::PROVIDER, 'provider'),
        DataFixture(Domain::class, self::DOMAIN),
        DataFixture(UserFixture::class, self::USER, 'user'),
    ]
    public function testAcsReauthDispatchesEventOfRefusal(): void
    {
        $events = $this->recordEvents();
        $userId = (int)DataFixtureStorageManager::getStorage()->get('user')->getId();
        $requestId = $this->startReauth($userId);

        $this->postResponse($this->createSignedResponse($requestId, null, ['authn_instant' => '-1 hour']));

        $reauth = $events->getOne(EventsInterface::REAUTH_AFTER);
        $this->assertFalse($reauth['result']->isVerified);
        $this->assertStringContainsString('not recent', (string)$reauth['result']->failureReason);
    }

    /**
     * Make the SSO services dispatch their events to a recorder. tearDown() removes them.
     */
    private function recordEvents(): EventRecorder
    {
        $om = $this->_objectManager;
        $events = new EventRecorder($om->get(EventManager::class));
        foreach ([UserResolver::class, AssertionConsumer::class, Reauthenticator::class] as $type) {
            $om->addSharedInstance($om->create($type, ['eventManager' => $events]), $type);
        }

        return $events;
    }

    /**
     * Start a re-authentication as the Reauth Start action does, and get the ID of its request.
     *
     * @param int $userId
     */
    private function startReauth(int $userId): string
    {
        $login = $this->_objectManager->get(AuthnRequestBuilder::class)->build(
            $this->provider,
            RequestPurpose::Reauth,
            $userId
        );
        $_COOKIE[RequestCookie::NAME] = $login->requestId;

        return $login->requestId;
    }

    /**
     * Take the result of the re-authentication that the ACS redirected to.
     *
     * @param int $userId
     */
    private function takeReauthResult(int $userId): ReauthResult
    {
        $location = (string)$this->getResponse()->getHeader('Location')?->getFieldValue();
        $this->assertSame(1, preg_match('#/token/([0-9a-f]{32})/#', $location, $matches), $location);

        $store = $this->_objectManager->get(ReauthResultStore::class);
        $this->assertNull($store->take($matches[1], $userId + 1000));

        $result = $store->take($matches[1], $userId);
        $this->assertNotNull($result);

        return $result;
    }

    /**
     * Get the last login log entry, with its flags.
     *
     * @return array<string,string|null>
     */
    private function getLastReauthLog(): array
    {
        $connection = $this->_objectManager->get(ResourceConnection::class)->getConnection();

        return $connection->fetchRow(
            $connection->select()
                ->from(
                    $connection->getTableName('visus_admin_sso_login_log'),
                    ['status', 'admin_user_id', 'is_test', 'is_reauth']
                )
                ->order('log_id DESC')
                ->limit(1)
        );
    }

    /**
     * Get the ID of the admin user of the integration tests, who tests the provider.
     */
    private function getTesterId(): int
    {
        return (int)$this->_objectManager->create(User::class)->loadByUsername(Bootstrap::ADMIN_NAME)->getId();
    }

    /**
     * Count each time the ACS keeps the admin session of the browser.
     *
     * @return object The counter, whose $count property holds the number of times
     */
    private function countBrowserSessionKeeps(): object
    {
        $counter = new class {
            /**
             * @var int
             */
            public int $count = 0;
        };
        $this->_objectManager->addSharedInstance(
            new readonly class ($this->_objectManager->get(AdminConfig::class), $counter) extends SessionCookieGuard {
                /**
                 * @param AdminConfig $adminConfig
                 * @param object $counter
                 */
                public function __construct(AdminConfig $adminConfig, private object $counter)
                {
                    parent::__construct($adminConfig);
                }

                #[\Override]
                public function keepBrowserSession(): void
                {
                    $this->counter->count++;
                }
            },
            SessionCookieGuard::class
        );

        return $counter;
    }

    /**
     * Take the result of the test that the ACS redirected to.
     *
     * @param int $testerId
     * @return array<string,mixed>
     */
    private function takeTestResult(int $testerId): array
    {
        $location = (string)$this->getResponse()->getHeader('Location')?->getFieldValue();
        $this->assertSame(1, preg_match('#/token/([0-9a-f]{32})/#', $location, $matches), $location);

        $result = $this->_objectManager->get(TestResultStore::class)->take($matches[1], $testerId);
        $this->assertIsArray($result);

        return $result;
    }

    /**
     * Start a login as the Login action does, and get the ID of its request.
     *
     * The test does not dispatch the Login action: a second dispatch in the same test does not reach the action.
     *
     * @param int|null $testerId The admin user who tests the provider, or null for a login
     */
    private function startLogin(?int $testerId = null): string
    {
        $login = $this->_objectManager->get(AuthnRequestBuilder::class)->build(
            $this->provider,
            $testerId === null ? RequestPurpose::Login : RequestPurpose::Test,
            $testerId
        );
        $_COOKIE[RequestCookie::NAME] = $login->requestId;

        return $login->requestId;
    }

    /**
     * Create a response with a signed assertion.
     *
     * @param string $requestId
     * @param string|null $key The key that signs, the key of the provider by default
     * @param array<string,mixed> $values
     */
    private function createSignedResponse(string $requestId, ?string $key = null, array $values = []): string
    {
        $endpoints = $this->_objectManager->get(Endpoints::class);
        $document = new SamlResponseBuilder(
            $endpoints->getAcsUrl($this->provider),
            $endpoints->getEntityId($this->provider),
            ['request_id' => $requestId] + $values
        )->build();
        SamlSigner::sign(SamlResponseBuilder::getAssertion($document), $key ?? $this->idpKey);

        return (string)$document->saveXML();
    }

    /**
     * Require encrypted assertions from the provider.
     *
     * @return string The certificate of the service provider key of the fixture, for which the IdP encrypts
     */
    private function requireEncryption(): string
    {
        $settings = $this->provider->getSettings();
        $settings['want_assertions_encrypted'] = true;
        $this->provider = $this->_objectManager->get(ProviderRepositoryInterface::class)->save(
            $this->provider->setSettings($settings)
        );

        return (string)DataFixtureStorageManager::getStorage()->get('key')->getX509Cert();
    }

    /**
     * Create a response with a signed assertion, which the IdP then encrypts.
     *
     * @param string $requestId
     * @param string $certificate The certificate for which the IdP encrypts
     * @param BlockEncryptionAlgorithm $algorithm
     * @param KeyTransportAlgorithm $transport
     * @param bool $isKeyInData
     * @param bool $isTampered
     */
    private function createEncryptedResponse(
        string $requestId,
        string $certificate,
        BlockEncryptionAlgorithm $algorithm = BlockEncryptionAlgorithm::Aes256Gcm,
        KeyTransportAlgorithm $transport = KeyTransportAlgorithm::RsaOaepMgf1p,
        bool $isKeyInData = true,
        bool $isTampered = false
    ): string {
        $document = new DOMDocument();
        $document->loadXML($this->createSignedResponse($requestId));
        SamlEncryptor::encrypt(
            SamlResponseBuilder::getAssertion($document),
            $certificate,
            $algorithm,
            $transport,
            $isKeyInData,
            $isTampered
        );

        return (string)$document->saveXML();
    }

    /**
     * Tell if the stored password of an admin user is the password.
     *
     * @param int $userId
     * @param string $password
     */
    private function hasPassword(int $userId, string $password): bool
    {
        $connection = $this->_objectManager->get(ResourceConnection::class)->getConnection();
        $hash = (string)$connection->fetchOne(
            $connection->select()
                ->from($connection->getTableName('admin_user'), 'password')
                ->where('user_id = ?', $userId)
        );

        return $this->_objectManager->get(EncryptorInterface::class)->isValidHash($password, $hash);
    }

    /**
     * Post a response to the ACS.
     *
     * @param string $xml
     */
    private function postResponse(string $xml): void
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST)
            ->setPostValue('SAMLResponse', base64_encode($xml));
        $this->dispatch(self::ACS_URI);
    }

    /**
     * Assert that the login failed with a reason.
     *
     * @param string $reason A part of the logged reason
     */
    private function assertLoginFailed(string $reason): void
    {
        $this->assertSame(303, $this->getResponse()->getHttpResponseCode());
        $this->assertFalse($this->_objectManager->get(AuthSession::class)->isLoggedIn());
        $this->assertStringContainsString(
            Acs::ERROR_PARAM . '=1',
            (string)$this->getResponse()->getHeader('Location')?->getFieldValue()
        );
        $log = $this->getLastLog();
        $this->assertSame('failure', $log['status']);
        $this->assertStringContainsString($reason, (string)$log['failure_reason']);
    }

    /**
     * Get the last login log entry.
     *
     * @return array<string,string|null>
     */
    private function getLastLog(): array
    {
        $connection = $this->_objectManager->get(ResourceConnection::class)->getConnection();

        return $connection->fetchRow(
            $connection->select()
                ->from(
                    $connection->getTableName('visus_admin_sso_login_log'),
                    ['status', 'failure_reason', 'admin_user_id', 'is_test']
                )
                ->order('log_id DESC')
                ->limit(1)
        );
    }
}
