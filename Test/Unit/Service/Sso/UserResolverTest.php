<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use Magento\Authorization\Model\Role;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Validator\Locale as LocaleValidator;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\ResourceModel\User\Collection as UserCollection;
use Magento\User\Model\ResourceModel\User\CollectionFactory as UserCollectionFactory;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Api\Data\IdentityInterface;
use Visus\AdminSsoLogin\Api\Data\IdentityInterfaceFactory;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Api\IdentityRepositoryInterface;
use Visus\AdminSsoLogin\Saml\Assertion\NameId;
use Visus\AdminSsoLogin\Service\Provider\ResolvedAttributes;
use Visus\AdminSsoLogin\Service\Sso\LoginException;
use Visus\AdminSsoLogin\Service\Sso\UserMatchOutcome;
use Visus\AdminSsoLogin\Service\Sso\UserResolver;

class UserResolverTest extends TestCase
{
    private const string EMAIL_FORMAT = 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress';

    /**
     * @var IdentityRepositoryInterface&Stub|IdentityRepositoryInterface&MockObject
     */
    private IdentityRepositoryInterface $identityRepository;

    /**
     * @var IdentityInterface&Stub|IdentityInterface&MockObject
     */
    private IdentityInterface $newIdentity;

    /**
     * @var DomainRepositoryInterface&Stub|DomainRepositoryInterface&MockObject
     */
    private DomainRepositoryInterface $domainRepository;

    /**
     * @var UserResource&Stub|UserResource&MockObject
     */
    private UserResource $userResource;

    /**
     * @var array<int,int|null> The role IDs of the existing users, by user ID
     */
    private array $users = [];

    /**
     * @var array<int,array<string,mixed>> The stored fields of the existing users, by user ID
     */
    private array $userData = [];

    /**
     * @var int[] The IDs of the users that have the email address of the tests
     */
    private array $usersWithEmail = [];

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->identityRepository = $this->createStub(IdentityRepositoryInterface::class);
        $this->newIdentity = $this->createIdentity(null);
        $this->domainRepository = $this->createStub(DomainRepositoryInterface::class);
        $this->userResource = $this->withUserResourceDefaults($this->createStub(UserResource::class));
    }

    public function testResolveGetsUserOfLinkedIdentity(): void
    {
        $this->identityRepository = $this->createMock(IdentityRepositoryInterface::class);
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $identity = $this->mockIdentity(5);
        $this->identityRepository->method('getByProviderAndNameId')->with(7, 'nameid-1')->willReturn($identity);
        $this->addUser(5);
        $identity->expects($this->once())->method('setEmail')->with('ada@example.com')->willReturnSelf();
        $identity->expects($this->once())->method('setAttributes')->with(['team' => ['blue']])->willReturnSelf();
        $identity->expects($this->once())->method('setLastLoginAt')->willReturnSelf();
        $this->identityRepository->expects($this->once())->method('save')->with($identity);
        $this->domainRepository->expects($this->never())->method('getByEmail');

        $user = $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(['email' => 'ada@example.com'], customAttributes: ['team' => ['blue']])
        );

        $this->assertSame(5, (int)$user->getId());
    }

    public function testResolveLinksUserWithEmailOfProviderDomain(): void
    {
        $this->newIdentity = $this->mockIdentity(null);
        $this->identityRepository = $this->createMock(IdentityRepositoryInterface::class);
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->givenNoIdentity();
        $this->givenDomainOfProvider(7);
        $this->addUser(5);
        $this->usersWithEmail = [5];
        $this->newIdentity->expects($this->once())->method('setAdminUserId')->with(5)->willReturnSelf();
        $this->newIdentity->expects($this->once())->method('setNameId')->with('ada@example.com')->willReturnSelf();
        $this->identityRepository->expects($this->once())->method('save')->with($this->newIdentity);

        $user = $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('ada@example.com', self::EMAIL_FORMAT),
            $this->createAttributes([])
        );

        $this->assertSame(5, (int)$user->getId());
    }

    public function testResolveMovesIdentityOfLinkedUserToNewNameId(): void
    {
        $this->identityRepository = $this->createMock(IdentityRepositoryInterface::class);
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->identityRepository->method('getByProviderAndNameId')->willThrowException(new NoSuchEntityException());
        $identity = $this->mockIdentity(5);
        $this->identityRepository->method('getByProviderAndAdminUser')->with(7, 5)->willReturn($identity);
        $this->givenDomainOfProvider(7);
        $this->addUser(5);
        $this->usersWithEmail = [5];
        $identity->expects($this->once())->method('setNameId')->with('transient-2')->willReturnSelf();
        $this->identityRepository->expects($this->once())->method('save')->with($identity);

        $user = $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('transient-2', 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient'),
            $this->createAttributes(['email' => 'ada@example.com'])
        );

        $this->assertSame(5, (int)$user->getId());
    }

    public function testResolveRefusesEmailOfOtherProviderDomain(): void
    {
        $this->identityRepository = $this->createMock(IdentityRepositoryInterface::class);
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->givenNoIdentity();
        $this->givenDomainOfProvider(8);
        $this->identityRepository->expects($this->never())->method('save');

        $this->expectException(LoginException::class);
        $this->expectExceptionMessage('does not belong to the identity provider');

        $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(['email' => 'ada@example.com'])
        );
    }

    public function testResolveRefusesEmailWithoutDomain(): void
    {
        $this->givenNoIdentity();
        $this->domainRepository->method('getByEmail')->willThrowException(new NoSuchEntityException());

        $this->expectException(LoginException::class);
        $this->expectExceptionMessage('does not belong to the identity provider');

        $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(['email' => 'ada@example.com'])
        );
    }

    public function testResolveRefusesLoginWithoutEmail(): void
    {
        $this->givenNoIdentity();

        $this->expectException(LoginException::class);
        $this->expectExceptionMessage('no email address');

        $this->createResolver()->resolve($this->createProvider(), new NameId('nameid-1'), $this->createAttributes([]));
    }

    public function testResolveRefusesUnknownEmailWithoutProvisioning(): void
    {
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->givenNoIdentity();
        $this->givenDomainOfProvider(7);

        $this->expectException(LoginException::class);
        $this->expectExceptionMessage('No admin user has the email address');

        $this->createResolver()->resolve(
            $this->createProvider(false),
            new NameId('nameid-1'),
            $this->createAttributes(['email' => 'ada@example.com'])
        );
    }

    public function testResolveCreatesUserWhenProviderProvisions(): void
    {
        $this->newIdentity = $this->mockIdentity(null);
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $this->givenNoIdentity();
        $this->givenDomainOfProvider(7);
        $this->userResource->expects($this->once())->method('save')->willReturnCallback(
            function (User $user): UserResource {
                $user->testId = 9;

                return $this->userResource;
            }
        );
        $this->newIdentity->expects($this->once())->method('setAdminUserId')->with(9)->willReturnSelf();

        $user = $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(
                ['email' => 'ada@example.com', 'firstname' => 'Ada', 'lastname' => 'Lovelace'],
                roleId: 3
            )
        );

        $this->assertSame(
            [
                'email' => 'ada@example.com',
                'firstname' => 'Ada',
                'lastname' => 'Lovelace',
                'username' => 'ada@example.com',
                'role_id' => 3,
            ],
            $user->savedData
        );
        $this->assertMatchesRegularExpression('/^Sso1[0-9a-f]{64}$/', $user->savedPassword);
    }

    public function testResolveCreatesUserWithEmailAsUsernameEvenWhenUsernameIsMapped(): void
    {
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $this->givenNoIdentity();
        $this->givenDomainOfProvider(7);
        $this->userResource->expects($this->once())->method('save')->willReturnCallback(
            function (User $user): UserResource {
                $user->testId = 9;

                return $this->userResource;
            }
        );

        $user = $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(
                ['email' => 'ada@example.com', 'username' => 'ada', 'firstname' => 'Ada', 'lastname' => 'Lovelace'],
                roleId: 3
            )
        );

        $this->assertSame('ada@example.com', $user->savedData['username']);
    }

    public function testResolveCreatesUserWithEmailOfFortyCharacters(): void
    {
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $email = str_repeat('a', 28) . '@example.com';
        $this->givenNoIdentity();
        $this->givenDomainOfProvider(7, $email);
        $this->userResource->expects($this->once())->method('save')->willReturnCallback(
            function (User $user): UserResource {
                $user->testId = 9;

                return $this->userResource;
            }
        );

        $user = $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(['email' => $email, 'firstname' => 'Ada', 'lastname' => 'Lovelace'], roleId: 3)
        );

        $this->assertSame(40, strlen($email));
        $this->assertSame($email, $user->savedData['username']);
    }

    /**
     * @param string $email
     */
    #[DataProvider('longEmailProvider')]
    public function testResolveCreatesUserWithGeneratedUsernameForLongEmail(string $email): void
    {
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $this->givenNoIdentity();
        $this->givenDomainOfProvider(7, $email);
        $this->userResource->expects($this->once())->method('save')->willReturnCallback(
            function (User $user): UserResource {
                $user->testId = 9;

                return $this->userResource;
            }
        );

        $user = $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(['email' => $email, 'firstname' => 'Ada', 'lastname' => 'Lovelace'], roleId: 3)
        );

        $expected = 'SSO_' . substr(hash('sha256', strtolower($email)), 0, 32);
        $this->assertSame($expected, $user->savedData['username']);
        $this->assertSame(36, strlen($user->savedData['username']));
        $this->assertSame($email, $user->savedData['email']);
    }

    /**
     * @return array<string,array{string}>
     */
    public static function longEmailProvider(): array
    {
        $local = str_repeat('a', 29);

        return [
            '41 characters' => [$local . '@example.com'],
            'mixed case' => [strtoupper($local) . '@Example.com'],
        ];
    }

    public function testResolveRefusesProvisioningWithoutNames(): void
    {
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $this->givenNoIdentity();
        $this->givenDomainOfProvider(7);
        $this->userResource->expects($this->never())->method('save');

        $this->expectException(LoginException::class);
        $this->expectExceptionMessage('no lastname');

        $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(['email' => 'ada@example.com', 'firstname' => 'Ada'], roleId: 3)
        );
    }

    public function testResolveRefusesDeniedUser(): void
    {
        $this->identityRepository = $this->createMock(IdentityRepositoryInterface::class);
        $this->identityRepository->expects($this->never())->method('getByProviderAndNameId');

        $this->expectException(LoginException::class);
        $this->expectExceptionMessage('denies them');

        $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(['email' => 'ada@example.com'], isDenied: true)
        );
    }

    public function testResolveSyncsRoleOfLinkedUser(): void
    {
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $identity = $this->createIdentity(5);
        $this->identityRepository->method('getByProviderAndNameId')->willReturn($identity);
        $this->addUser(5, 2);
        $this->userResource->expects($this->once())->method('save');

        $user = $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes([], roleId: 4, isRoleSynced: true)
        );

        $this->assertSame(['role_id' => 4], $user->savedData);
    }

    public function testResolveKeepsRoleWhenNotSynced(): void
    {
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $this->identityRepository->method('getByProviderAndNameId')->willReturn($this->createIdentity(5));
        $this->addUser(5, 2);
        $this->userResource->expects($this->never())->method('save');

        $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes([], roleId: 4)
        );
    }

    public function testResolveSyncsMappedFieldsOfLinkedUser(): void
    {
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $this->identityRepository->method('getByProviderAndNameId')->willReturn($this->createIdentity(5));
        $this->addUser(5, data: ['firstname' => 'Ada', 'lastname' => 'Byron', 'interface_locale' => 'en_US']);
        $this->userResource->expects($this->once())->method('save');

        $user = $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes([
                'email' => 'ada@example.org',
                'username' => 'ada2',
                'firstname' => 'Ada',
                'lastname' => 'Lovelace',
                'interface_locale' => 'fr_FR',
            ])
        );

        $this->assertSame(['lastname' => 'Lovelace', 'interface_locale' => 'fr_FR'], $user->savedData);
    }

    public function testResolveLeavesOutLocaleThatMagentoDoesNotOffer(): void
    {
        $this->identityRepository->method('getByProviderAndNameId')->willReturn($this->createIdentity(5));
        $this->addUser(5, data: ['firstname' => 'Ada', 'interface_locale' => 'en_US']);

        $user = $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(['firstname' => 'Augusta', 'interface_locale' => '../../../etc/passwd'])
        );

        $this->assertSame(['firstname' => 'Augusta'], $user->savedData);
    }

    public function testResolveCreatesUserWithoutLocaleThatMagentoDoesNotOffer(): void
    {
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->givenNoIdentity();
        $this->givenDomainOfProvider(7);
        $this->userResource->method('save')->willReturnCallback(function (User $user): UserResource {
            $user->testId = 9;

            return $this->userResource;
        });

        $user = $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(
                [
                    'email' => 'ada@example.com',
                    'firstname' => 'Ada',
                    'lastname' => 'Lovelace',
                    'interface_locale' => 'xx_INVALID',
                ],
                roleId: 3
            )
        );

        $this->assertArrayNotHasKey('interface_locale', $user->savedData);
    }

    public function testResolveSavesRoleAndFieldsOnce(): void
    {
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $this->identityRepository->method('getByProviderAndNameId')->willReturn($this->createIdentity(5));
        $this->addUser(5, 2, ['firstname' => 'Ada']);
        $this->userResource->expects($this->once())->method('save');

        $user = $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(['firstname' => 'Augusta'], roleId: 4, isRoleSynced: true)
        );

        $this->assertSame(['role_id' => 4, 'firstname' => 'Augusta'], $user->savedData);
    }

    public function testResolveDoesNotSaveUnchangedFields(): void
    {
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $this->identityRepository->method('getByProviderAndNameId')->willReturn($this->createIdentity(5));
        $this->addUser(5, data: ['firstname' => 'Ada', 'lastname' => 'Lovelace']);
        $this->userResource->expects($this->never())->method('save');

        $this->createResolver()->resolve(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(['email' => 'other@example.com', 'firstname' => 'Ada', 'lastname' => 'Lovelace'])
        );
    }

    public function testPreviewFindsUserOfLinkedIdentityWithoutSaving(): void
    {
        $this->identityRepository = $this->createMock(IdentityRepositoryInterface::class);
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $this->identityRepository->method('getByProviderAndNameId')->willReturn($this->createIdentity(5));
        $this->addUser(5, 2);
        $this->givenNothingIsSaved();

        $match = $this->createResolver()->preview(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes([], roleId: 4, isRoleSynced: true)
        );

        $this->assertSame(UserMatchOutcome::Existing, $match->outcome);
        $this->assertSame(5, (int)$match->user?->getId());
        $this->assertSame(4, $match->roleId);
        $this->assertNull($match->reason);
    }

    public function testPreviewKeepsRoleWhenNotSynced(): void
    {
        $this->identityRepository->method('getByProviderAndNameId')->willReturn($this->createIdentity(5));
        $this->addUser(5, 2);

        $match = $this->createResolver()->preview(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes([], roleId: 4)
        );

        $this->assertNull($match->roleId);
    }

    public function testPreviewLinksUserWithEmailOfProviderDomain(): void
    {
        $this->identityRepository = $this->createMock(IdentityRepositoryInterface::class);
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $this->givenNoIdentity();
        $this->givenDomainOfProvider(7);
        $this->addUser(5);
        $this->usersWithEmail = [5];
        $this->givenNothingIsSaved();

        $match = $this->createResolver()->preview(
            $this->createProvider(),
            new NameId('ada@example.com', self::EMAIL_FORMAT),
            $this->createAttributes([])
        );

        $this->assertSame(UserMatchOutcome::Link, $match->outcome);
        $this->assertSame(5, (int)$match->user?->getId());
    }

    public function testPreviewCreatesUserWhenProviderProvisions(): void
    {
        $this->identityRepository = $this->createMock(IdentityRepositoryInterface::class);
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $this->givenNoIdentity();
        $this->givenDomainOfProvider(7);
        $this->givenNothingIsSaved();

        $match = $this->createResolver()->preview(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes(
                ['email' => 'ada@example.com', 'firstname' => 'Ada', 'lastname' => 'Lovelace'],
                roleId: 3
            )
        );

        $this->assertSame(UserMatchOutcome::Create, $match->outcome);
        $this->assertNull($match->user);
        $this->assertSame(3, $match->roleId);
    }

    /**
     * @param array<string,string> $userFields
     * @param bool $autoProvision
     * @param bool $isDenied
     * @param string $reason
     */
    #[DataProvider('refusedPreviewProvider')]
    public function testPreviewRefusesLikeResolve(
        array $userFields,
        bool $autoProvision,
        bool $isDenied,
        string $reason
    ): void {
        $this->identityRepository = $this->createMock(IdentityRepositoryInterface::class);
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->userResource = $this->withUserResourceDefaults($this->createMock(UserResource::class));
        $this->givenNoIdentity();
        $this->givenDomainOfProvider(7);
        $this->givenNothingIsSaved();

        $match = $this->createResolver()->preview(
            $this->createProvider($autoProvision),
            new NameId('nameid-1'),
            $this->createAttributes($userFields, roleId: 3, isDenied: $isDenied)
        );

        $this->assertSame(UserMatchOutcome::Refused, $match->outcome);
        $this->assertStringContainsString($reason, (string)$match->reason);
    }

    /**
     * @return array<string,array{array<string,string>,bool,bool,string}>
     */
    public static function refusedPreviewProvider(): array
    {
        return [
            'denied' => [['email' => 'ada@example.com'], true, true, 'denies them'],
            'no email' => [[], true, false, 'no email address'],
            'no provisioning' => [['email' => 'ada@example.com'], false, false, 'No admin user has the email'],
            'no names' => [['email' => 'ada@example.com', 'firstname' => 'Ada'], true, false, 'no lastname'],
        ];
    }

    public function testPreviewRefusesIdentityOfDeletedUser(): void
    {
        $this->identityRepository->method('getByProviderAndNameId')->willReturn($this->createIdentity(5));

        $match = $this->createResolver()->preview(
            $this->createProvider(),
            new NameId('nameid-1'),
            $this->createAttributes([])
        );

        $this->assertSame(UserMatchOutcome::Refused, $match->outcome);
        $this->assertStringContainsString('does not exist', (string)$match->reason);
    }

    public function testGetEmailPrefersMappedAttribute(): void
    {
        $resolver = $this->createResolver();

        $this->assertSame(
            'mapped@example.com',
            $resolver->getEmail(
                new NameId('ada@example.com', self::EMAIL_FORMAT),
                $this->createAttributes(['email' => 'mapped@example.com'])
            )
        );
        $this->assertSame(
            'ada@example.com',
            $resolver->getEmail(new NameId('ada@example.com', self::EMAIL_FORMAT), $this->createAttributes([]))
        );
        $this->assertSame(
            'ada@example.com',
            $resolver->getEmail(new NameId('ada@example.com'), $this->createAttributes([]))
        );
        $this->assertSame(
            'ada@example.com',
            $resolver->getEmail(
                new NameId('ada@example.com', 'urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified'),
                $this->createAttributes([])
            )
        );
        $this->assertNull($resolver->getEmail(new NameId('ada'), $this->createAttributes([])));
        $this->assertNull($resolver->getEmail(
            new NameId('ada@example.com', 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent'),
            $this->createAttributes([])
        ));
    }

    /**
     * Expect that the resolver saves nothing: no admin user and no identity.
     */
    private function givenNothingIsSaved(): void
    {
        $this->userResource->expects($this->never())->method('save');
        $this->identityRepository->expects($this->never())->method('save');
    }

    /**
     * @return void
     */
    private function givenNoIdentity(): void
    {
        $this->identityRepository->method('getByProviderAndNameId')
            ->willThrowException(new NoSuchEntityException());
        $this->identityRepository->method('getByProviderAndAdminUser')
            ->willThrowException(new NoSuchEntityException());
    }

    /**
     * @param int $providerId The provider of the domain of the email address
     * @param string $email
     */
    private function givenDomainOfProvider(int $providerId, string $email = 'ada@example.com'): void
    {
        $domain = $this->createStub(DomainInterface::class);
        $domain->method('getProviderId')->willReturn($providerId);
        $this->domainRepository->method('getByEmail')->with($email)->willReturn($domain);
    }

    /**
     * Add an existing admin user.
     *
     * @param int $id
     * @param int|null $roleId
     * @param array<string,mixed> $data The stored fields of the user
     */
    private function addUser(int $id, ?int $roleId = null, array $data = []): void
    {
        $this->users[$id] = $roleId;
        $this->userData[$id] = $data;
    }

    /**
     * Create an identity that the test does not verify.
     *
     * @param int|null $adminUserId
     * @return IdentityInterface&Stub
     */
    private function createIdentity(?int $adminUserId): IdentityInterface
    {
        return $this->withIdentityDefaults($this->createStub(IdentityInterface::class), $adminUserId);
    }

    /**
     * Create an identity that the test sets expectations on.
     *
     * @param int|null $adminUserId
     * @return IdentityInterface&MockObject
     */
    private function mockIdentity(?int $adminUserId): IdentityInterface
    {
        return $this->withIdentityDefaults($this->createMock(IdentityInterface::class), $adminUserId);
    }

    /**
     * Give the identity, a stub or a mock, its admin user and setters that return the identity.
     *
     * @param Stub $identity
     * @param int|null $adminUserId
     * @return Stub
     */
    private function withIdentityDefaults(Stub $identity, ?int $adminUserId): Stub
    {
        $identity->method('getAdminUserId')->willReturn($adminUserId);
        $setters = ['setProviderId', 'setAdminUserId', 'setNameId', 'setEmail', 'setAttributes', 'setLastLoginAt'];
        foreach ($setters as $method) {
            $identity->method($method)->willReturnSelf();
        }

        return $identity;
    }

    /**
     * Let the user resource, a stub or a mock, load the existing users of the test.
     *
     * @param Stub $userResource
     * @return Stub
     */
    private function withUserResourceDefaults(Stub $userResource): Stub
    {
        $userResource->method('load')->willReturnCallback(function (User $user, int $id): UserResource {
            if (array_key_exists($id, $this->users)) {
                $user->testId = $id;
                $user->testRoleId = $this->users[$id];
                $user->testData = $this->userData[$id] ?? [];
            }

            return $this->userResource;
        });
        $userResource->method('getConnection')->willReturn($this->createStub(AdapterInterface::class));

        return $userResource;
    }

    /**
     * @param bool $autoProvision
     */
    private function createProvider(bool $autoProvision = true): ProviderInterface
    {
        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('getProviderId')->willReturn(7);
        $provider->method('isAutoProvision')->willReturn($autoProvision);

        return $provider;
    }

    /**
     * @param array<string,string> $userFields
     * @param array<string,string[]> $customAttributes
     * @param int|null $roleId
     * @param bool $isDenied
     * @param bool $isRoleSynced
     */
    private function createAttributes(
        array $userFields,
        array $customAttributes = [],
        ?int $roleId = null,
        bool $isDenied = false,
        bool $isRoleSynced = false
    ): ResolvedAttributes {
        return new ResolvedAttributes($userFields, $customAttributes, $roleId, false, $isDenied, $isRoleSynced);
    }

    /**
     * @return UserResolver
     */
    private function createResolver(): UserResolver
    {
        $identityFactory = $this->createStub(IdentityInterfaceFactory::class);
        $identityFactory->method('create')->willReturn($this->newIdentity);

        $userFactory = $this->createStub(UserFactory::class);
        $userFactory->method('create')->willReturnCallback(fn (): User => $this->createUser());

        $collection = $this->createStub(UserCollection::class);
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('getSize')->willReturnCallback(fn (): int => count($this->usersWithEmail));
        $collection->method('getFirstItem')->willReturnCallback(function (): User {
            $user = $this->createUser();
            $user->testId = $this->usersWithEmail[0];

            return $user;
        });
        $collectionFactory = $this->createStub(UserCollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);

        $localeValidator = $this->createStub(LocaleValidator::class);
        $localeValidator->method('isValid')->willReturnCallback(
            static fn ($locale): bool => in_array($locale, ['en_US', 'fr_FR'], true)
        );

        return new UserResolver(
            $this->identityRepository,
            $identityFactory,
            $this->domainRepository,
            $userFactory,
            $this->userResource,
            $collectionFactory,
            $localeValidator,
            $this->createStub(EventManager::class),
            $this->createStub(EncryptorInterface::class)
        );
    }

    /**
     * Create an admin user that records what the resolver sets.
     */
    private function createUser(): User
    {
        $role = $this->createStub(Role::class);

        return new class ($role) extends User {
            /**
             * @var int|null
             */
            public ?int $testId = null;

            /**
             * @var int|null
             */
            public ?int $testRoleId = null;

            /**
             * @var array<string,mixed> The stored fields
             */
            public array $testData = [];

            /**
             * @var array<string,mixed>
             */
            public array $savedData = [];

            /**
             * @var string
             */
            public string $savedPassword = '';

            /**
             * @param Role&MockObject $role
             * @SuppressWarnings(PHPMD.MissingParentConstructor)
             */
            public function __construct(private readonly Role $role)
            {
            }

            /**
             * @inheritDoc
             */
            public function getId()
            {
                return $this->testId;
            }

            /**
             * @inheritDoc
             */
            public function getRole()
            {
                $this->role->method('getId')->willReturn($this->testRoleId);

                return $this->role;
            }

            /**
             * @inheritDoc
             */
            public function getData($key = '', $index = null)
            {
                return $key === '' ? $this->testData : ($this->testData[$key] ?? null);
            }

            /**
             * @inheritDoc
             */
            public function setData($key, $value = null)
            {
                $this->savedData[$key] = $value;
                $this->testData[$key] = $value;

                return $this;
            }

            /**
             * @inheritDoc
             */
            public function setPassword($password)
            {
                $this->savedPassword = $password;

                return $this;
            }

            /**
             * @inheritDoc
             */
            public function setIsActive($isActive)
            {
                return $this;
            }
        };
    }
}
