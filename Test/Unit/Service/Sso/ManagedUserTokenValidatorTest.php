<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use DateTimeImmutable;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Integration\Api\Data\UserToken;
use Magento\Integration\Api\Data\UserTokenDataInterface;
use Magento\Integration\Model\CustomUserContext;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\Config;
use Visus\AdminSsoLogin\Model\ResourceModel\ApiToken as ApiTokenResource;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;
use Visus\AdminSsoLogin\Service\Sso\ManagedUserTokenValidator;

/**
 * Unit tests of the validator that refuses the API tokens of SSO-managed admin users.
 */
class ManagedUserTokenValidatorTest extends TestCase
{
    public function testValidateSkipsCustomerAndIntegrationTokens(): void
    {
        $identityResource = $this->createMock(IdentityResource::class);
        $identityResource->expects($this->never())->method('hasAdminUser');

        $userFactory = $this->createMock(UserFactory::class);
        $userFactory->expects($this->never())->method('create');
        $validator = new ManagedUserTokenValidator(
            new ManagedUser($identityResource, $this->createDomainRepository()),
            $userFactory,
            $this->createStub(UserResource::class),
            $this->createConfig(true),
            $this->createStub(ApiTokenResource::class)
        );

        $validator->validate($this->createToken(UserContextInterface::USER_TYPE_CUSTOMER));
        $validator->validate($this->createToken(UserContextInterface::USER_TYPE_INTEGRATION));
    }

    public function testValidateRefusesTokenWhenIdentitiesCannotBeRead(): void
    {
        $identityResource = $this->createStub(IdentityResource::class);
        $identityResource->method('hasAdminUser')->willThrowException(new LocalizedException(__('Read failed.')));
        $validator = $this->createValidator($identityResource, 7);

        $this->expectException(AuthorizationException::class);

        $validator->validate($this->createToken(UserContextInterface::USER_TYPE_ADMIN));
    }

    public function testValidateLeavesTokenOfDeletedUserToMagento(): void
    {
        $identityResource = $this->createMock(IdentityResource::class);
        $identityResource->expects($this->never())->method('hasAdminUser');
        $validator = $this->createValidator($identityResource, null);

        $validator->validate($this->createToken(UserContextInterface::USER_TYPE_ADMIN));
    }

    public function testValidateAcceptsTokenOfManagedUserIssuedAfterReauth(): void
    {
        $apiTokenResource = $this->createMock(ApiTokenResource::class);
        $apiTokenResource->expects($this->once())->method('isActive')
            ->with(7, '2026-11-17 09:30:15')
            ->willReturn(true);
        $validator = $this->createValidator($this->createIdentityResource(true), 7, true, $apiTokenResource);

        // The issue time is in another time zone than UTC, as the validator receives it from a reader.
        $validator->validate($this->createToken(
            UserContextInterface::USER_TYPE_ADMIN,
            new DateTimeImmutable('2026-11-17 10:30:15', new \DateTimeZone('+01:00'))
        ));
        $this->addToAssertionCount(1);
    }

    public function testValidateRefusesTokenOfManagedUserThatIsNotRecordedOrExpired(): void
    {
        $apiTokenResource = $this->createStub(ApiTokenResource::class);
        $apiTokenResource->method('isActive')->willReturn(false);
        $validator = $this->createValidator($this->createIdentityResource(true), 7, true, $apiTokenResource);

        $this->expectException(AuthorizationException::class);

        $validator->validate($this->createToken(UserContextInterface::USER_TYPE_ADMIN));
    }

    public function testValidateRefusesRecordedTokenWhenSettingIsOff(): void
    {
        $apiTokenResource = $this->createMock(ApiTokenResource::class);
        $apiTokenResource->expects($this->never())->method('isActive');
        $validator = $this->createValidator($this->createIdentityResource(true), 7, false, $apiTokenResource);

        $this->expectException(AuthorizationException::class);

        $validator->validate($this->createToken(UserContextInterface::USER_TYPE_ADMIN));
    }

    public function testValidateRefusesTokenWhenRecordsCannotBeRead(): void
    {
        $apiTokenResource = $this->createStub(ApiTokenResource::class);
        $apiTokenResource->method('isActive')->willThrowException(new LocalizedException(__('Read failed.')));
        $validator = $this->createValidator($this->createIdentityResource(true), 7, true, $apiTokenResource);

        $this->expectException(AuthorizationException::class);

        $validator->validate($this->createToken(UserContextInterface::USER_TYPE_ADMIN));
    }

    /**
     * Create the validator, with an admin user that the resource model loads.
     *
     * @param IdentityResource $identityResource
     * @param int|null $loadedUserId The ID of the loaded user, or null when the user does not exist
     * @param bool $isApiTokenEnabled
     * @param ApiTokenResource|null $apiTokenResource Null for one that knows no token
     */
    private function createValidator(
        IdentityResource $identityResource,
        ?int $loadedUserId,
        bool $isApiTokenEnabled = true,
        ?ApiTokenResource $apiTokenResource = null
    ): ManagedUserTokenValidator {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn($loadedUserId);
        $user->method('getEmail')->willReturn('ada@example.com');
        $user->method('getOrigData')->willReturn('ada@example.com');

        $userFactory = $this->createStub(UserFactory::class);
        $userFactory->method('create')->willReturn($user);

        $userResource = $this->createMock(UserResource::class);
        $userResource->expects($this->once())->method('load')->with($user, 7);

        return new ManagedUserTokenValidator(
            new ManagedUser($identityResource, $this->createDomainRepository()),
            $userFactory,
            $userResource,
            $this->createConfig($isApiTokenEnabled),
            $apiTokenResource ?? $this->createStub(ApiTokenResource::class)
        );
    }

    /**
     * Create the configuration, with the API tokens of SSO accounts turned on or off.
     *
     * @param bool $isApiTokenEnabled
     */
    private function createConfig(bool $isApiTokenEnabled): Config
    {
        $config = $this->createStub(Config::class);
        $config->method('isApiTokenEnabled')->willReturn($isApiTokenEnabled);

        return $config;
    }

    /**
     * Create the identity resource, which finds a linked identity for every user or for none.
     *
     * @param bool $isLinked
     */
    private function createIdentityResource(bool $isLinked): IdentityResource
    {
        $identityResource = $this->createStub(IdentityResource::class);
        $identityResource->method('hasAdminUser')->willReturn($isLinked);

        return $identityResource;
    }

    /**
     * Create a domain repository that knows no domain.
     */
    private function createDomainRepository(): DomainRepositoryInterface
    {
        $domainRepository = $this->createStub(DomainRepositoryInterface::class);
        $domainRepository->method('getByEmail')->willThrowException(new NoSuchEntityException(__('No domain.')));

        return $domainRepository;
    }

    /**
     * Create a token of user 7.
     *
     * @param int $userType
     * @param DateTimeImmutable|null $issued Null for now
     */
    private function createToken(int $userType, ?DateTimeImmutable $issued = null): UserToken
    {
        $data = $this->createStub(UserTokenDataInterface::class);
        $data->method('getIssued')->willReturn($issued ?? new DateTimeImmutable());
        $data->method('getExpires')->willReturn(new DateTimeImmutable('+1 hour'));

        return new UserToken(new CustomUserContext(7, $userType), $data);
    }
}
