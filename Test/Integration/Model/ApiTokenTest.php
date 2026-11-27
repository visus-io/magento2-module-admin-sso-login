<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Model;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Exception\AuthenticationException;
use Magento\Integration\Api\UserTokenIssuerInterface;
use Magento\Integration\Model\CustomUserContext;
use Magento\Integration\Model\UserToken\UserTokenParametersFactory;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TwoFactorAuth\Api\AdminTokenServiceInterface as TfaAdminTokenServiceInterface;
use Magento\TwoFactorAuth\Api\GoogleAuthenticateInterface;
use Magento\User\Model\User;
use Magento\User\Test\Fixture\User as UserFixture;
use Magento\Webapi\Model\Authorization\TokenUserContext;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\DomainInterfaceFactory;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain as DomainResource;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Identity;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

/**
 * Integration tests of the web API access of admin users that single sign-on manages.
 *
 * REST, SOAP and GraphQL all read bearer tokens through TokenUserContext.
 */
#[DbIsolation(true)]
class ApiTokenTest extends TestCase
{
    private const string PASSWORD = 'password123';
    private const string REFUSAL = 'This account signs in through single sign-on. Enter your email address to sign in.';

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(
            UserFixture::class,
            ['username' => 'domain', 'email' => 'domain@example.com', 'password' => self::PASSWORD, 'role_id' => 1],
            'user'
        ),
    ]
    public function testTokenIssuedBeforeDomainStopsWorking(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $user = $fixtures->get('user');
        $token = $this->issueToken($user);
        $this->assertSame((int)$user->getId(), $this->readToken($token));

        // The test adds the domain after it issued and read the token.
        $objectManager = Bootstrap::getObjectManager();
        $domain = $objectManager->get(DomainRepositoryInterface::class)->save(
            $objectManager->get(DomainInterfaceFactory::class)->create()
                ->setDomain('example.com')
                ->setProviderId((int)$fixtures->get('provider')->getProviderId())
        );
        $objectManager->get(DomainResource::class)->markVerified(
            (int)$domain->getDomainId(),
            (string)$domain->getDomain(),
            (string)$domain->getVerificationKey()
        );

        $this->assertNull($this->readToken($token));
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(
            UserFixture::class,
            [
                'username' => 'linked',
                'email' => 'linked@other.example.org',
                'password' => self::PASSWORD,
                'role_id' => 1,
            ],
            'user'
        ),
        DataFixture(
            Identity::class,
            ['provider_id' => '$provider.provider_id$', 'admin_user_id' => '$user.id$', 'email' => '$user.email$']
        ),
    ]
    public function testTokenOfLinkedUserIsRefused(): void
    {
        // The token issuer does not check the user, so it issues a token that the web API then refuses.
        $token = $this->issueToken(DataFixtureStorageManager::getStorage()->get('user'));

        $this->assertNull($this->readToken($token));
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.com']),
        DataFixture(
            UserFixture::class,
            ['username' => 'local', 'email' => 'local@other.example.org', 'password' => self::PASSWORD, 'role_id' => 1],
            'user'
        ),
    ]
    public function testTokenOfOtherUserKeepsWorking(): void
    {
        $user = DataFixtureStorageManager::getStorage()->get('user');

        $this->assertSame((int)$user->getId(), $this->readToken($this->issueToken($user)));
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.com']),
        DataFixture(
            UserFixture::class,
            ['username' => 'domain', 'email' => 'domain@example.com', 'password' => self::PASSWORD, 'role_id' => 1]
        ),
    ]
    public function testTwoFactorTokenEndpointRefusesDomainUser(): void
    {
        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage(self::REFUSAL);

        Bootstrap::getObjectManager()->get(TfaAdminTokenServiceInterface::class)
            ->createAdminAccessToken('domain', self::PASSWORD);
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.com']),
        DataFixture(
            UserFixture::class,
            ['username' => 'domain', 'email' => 'domain@example.com', 'password' => self::PASSWORD, 'role_id' => 1]
        ),
    ]
    public function testGoogleTokenEndpointRefusesDomainUser(): void
    {
        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage(self::REFUSAL);

        Bootstrap::getObjectManager()->get(GoogleAuthenticateInterface::class)
            ->createAdminAccessToken('domain', self::PASSWORD, '123456');
    }

    /**
     * Issue an admin token, as the token endpoint does after the password check.
     *
     * @param User $user
     */
    private function issueToken(User $user): string
    {
        $objectManager = Bootstrap::getObjectManager();

        return $objectManager->get(UserTokenIssuerInterface::class)->create(
            new CustomUserContext((int)$user->getId(), UserContextInterface::USER_TYPE_ADMIN),
            $objectManager->get(UserTokenParametersFactory::class)->create()
        );
    }

    /**
     * Read a bearer token as the web API does.
     *
     * @param string $token
     * @return int|null The ID of the admin user, or null when the web API refuses the token
     */
    private function readToken(string $token): ?int
    {
        $objectManager = Bootstrap::getObjectManager();
        $request = $objectManager->create(HttpRequest::class);
        $request->getHeaders()->addHeaderLine('Authorization', 'Bearer ' . $token);
        $context = $objectManager->create(TokenUserContext::class, ['request' => $request]);
        $userId = $context->getUserId();

        return $userId === null ? null : (int)$userId;
    }
}
