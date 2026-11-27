<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\ApiToken;

use DateTimeImmutable;
use DateTimeZone;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Integration\Api\Data\UserToken;
use Magento\Integration\Api\Data\UserTokenDataInterface;
use Magento\Integration\Api\UserTokenIssuerInterface;
use Magento\Integration\Api\UserTokenReaderInterface;
use Magento\Integration\Api\UserTokenRevokerInterface;
use Magento\Integration\Model\CustomUserContext;
use Magento\Integration\Model\UserToken\UserTokenParameters;
use Magento\Integration\Model\UserToken\UserTokenParametersFactory;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\Config;
use Visus\AdminSsoLogin\Model\ResourceModel\ApiToken as ApiTokenResource;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;
use Visus\AdminSsoLogin\Service\ApiToken\TokenIssuer;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;
use Visus\AdminSsoLogin\Service\Sso\Reauth;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;
use Visus\AdminSsoLogin\Test\Unit\Double\AuthSession as AuthSessionDouble;

/**
 * Unit tests of the issue of API tokens to admin users that single sign-on manages.
 */
class TokenIssuerTest extends TestCase
{
    /**
     * @var Reauth&Stub|Reauth&MockObject
     */
    private Reauth $reauth;

    /**
     * @var UserTokenIssuerInterface&Stub|UserTokenIssuerInterface&MockObject
     */
    private UserTokenIssuerInterface $tokenIssuer;

    /**
     * @var ApiTokenResource&MockObject
     */
    private MockObject $apiTokenResource;

    /**
     * @var UserTokenRevokerInterface&Stub
     */
    private Stub $tokenRevoker;

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->reauth = $this->createStub(Reauth::class);
        $this->tokenIssuer = $this->createStub(UserTokenIssuerInterface::class);
        $this->apiTokenResource = $this->createMock(ApiTokenResource::class);
        $this->tokenRevoker = $this->createStub(UserTokenRevokerInterface::class);
    }

    public function testIssueRecordsTokenWithShorterLifetimeOfModule(): void
    {
        $this->reauth = $this->createMock(Reauth::class);
        $this->tokenIssuer = $this->createMock(UserTokenIssuerInterface::class);
        $this->reauth->expects($this->once())->method('consume')->with(7)->willReturn(true);
        $this->tokenIssuer->expects($this->once())->method('create')
            ->with(
                $this->callback(fn (UserContextInterface $context): bool => $context->getUserId() === 7
                    && $context->getUserType() === UserContextInterface::USER_TYPE_ADMIN),
                $this->anything()
            )
            ->willReturn('jwt-token');
        $this->apiTokenResource->expects($this->once())->method('record')
            ->with(7, 3, '2026-11-17 09:00:00', '2026-11-17 10:00:00', '203.0.113.9');

        // The lifetime of Magento is 4 hours. The lifetime of the module, 60 minutes, is shorter.
        $issued = $this->createIssuer(true, true, 60)->issue($this->createUser());

        $this->assertSame('jwt-token', $issued->token);
        $this->assertSame('2026-11-17 10:00:00', $issued->expiresAt->format('Y-m-d H:i:s'));
    }

    public function testIssueKeepsShorterLifetimeOfMagento(): void
    {
        $this->reauth->method('consume')->willReturn(true);
        $this->tokenIssuer->method('create')->willReturn('jwt-token');
        $this->apiTokenResource->expects($this->once())->method('record')
            ->with(7, 3, '2026-11-17 09:00:00', '2026-11-17 13:00:00', '203.0.113.9');

        $this->createIssuer(true, true, 600)->issue($this->createUser());
    }

    /**
     * Create the issuer. The reader reads every token as issued at 09:00 UTC, with the lifetime of Magento of 4 hours.
     *
     * @param bool $isEnabled
     * @param bool $isManaged
     * @param int $lifetime The lifetime of the module, in minutes
     */
    private function createIssuer(bool $isEnabled, bool $isManaged, int $lifetime = 60): TokenIssuer
    {
        $config = $this->createStub(Config::class);
        $config->method('isApiTokenEnabled')->willReturn($isEnabled);
        $config->method('getApiTokenLifetime')->willReturn($lifetime);

        $identityResource = $this->createStub(IdentityResource::class);
        $identityResource->method('hasAdminUser')->willReturn($isManaged);
        $identityResource->method('getProviderIdsByAdminUser')->willReturn($isManaged ? [3] : []);
        $domainRepository = $this->createStub(DomainRepositoryInterface::class);
        $domainRepository->method('getByEmail')->willThrowException(new NoSuchEntityException(__('No domain.')));

        $authSession = $this->createStub(AuthSessionDouble::class);
        // A session that is not an SSO session: the provider comes from the linked identity.
        $authSession->method('getData')->willReturn(null);
        $authSession->method('getUser')->willReturn(null);

        $data = $this->createStub(UserTokenDataInterface::class);
        $data->method('getIssued')->willReturn(new DateTimeImmutable('2026-11-17 09:00:00', new DateTimeZone('UTC')));
        $data->method('getExpires')->willReturn(new DateTimeImmutable('2026-11-17 13:00:00', new DateTimeZone('UTC')));
        $tokenReader = $this->createStub(UserTokenReaderInterface::class);
        $tokenReader->method('read')->willReturn(
            new UserToken(new CustomUserContext(7, UserContextInterface::USER_TYPE_ADMIN), $data)
        );

        $parametersFactory = $this->createStub(UserTokenParametersFactory::class);
        $parametersFactory->method('create')->willReturn($this->createStub(UserTokenParameters::class));

        $remoteAddress = $this->createStub(RemoteAddress::class);
        $remoteAddress->method('getRemoteAddress')->willReturn('203.0.113.9');

        return new TokenIssuer(
            $config,
            new ManagedUser($identityResource, $domainRepository),
            $this->reauth,
            new SsoSession($authSession),
            $this->tokenIssuer,
            $tokenReader,
            $this->tokenRevoker,
            $parametersFactory,
            $this->apiTokenResource,
            $remoteAddress,
            $this->createStub(EventManager::class)
        );
    }

    /**
     * Create admin user 7.
     */
    private function createUser(): User
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(7);
        $user->method('getEmail')->willReturn('ada@example.com');
        $user->method('getOrigData')->willReturn('ada@example.com');

        return $user;
    }
}
