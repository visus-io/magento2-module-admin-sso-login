<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\Sso;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Visus\AdminSsoLogin\Api\Data\DomainInterface;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\Sso\ManagedFields;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;

class ManagedFieldsTest extends TestCase
{
    /**
     * @var IdentityResource&MockObject
     */
    private IdentityResource $identityResource;

    /**
     * @var DomainRepositoryInterface&Stub|DomainRepositoryInterface&MockObject
     */
    private DomainRepositoryInterface $domainRepository;

    /**
     * @var array<int,array<string,string|null>> The attribute mapping of each provider, by provider ID
     */
    private array $mappings = [];

    /**
     * @var array<int,array<string,mixed>> The role mapping of each provider, by provider ID
     */
    private array $roleMappings = [];

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->identityResource = $this->createMock(IdentityResource::class);
        $this->domainRepository = $this->createStub(DomainRepositoryInterface::class);
    }

    public function testUnmanagedUserHasNoFields(): void
    {
        $this->givenIdentityProviders([]);
        $this->givenNoDomain();

        $this->assertSame([], $this->createManagedFields()->getFields($this->createUser()));
    }

    public function testIdentityProviderMappingAddsFields(): void
    {
        $this->givenIdentityProviders([3]);
        $this->givenNoDomain();
        $this->mappings[3] = ['email' => 'mail', 'firstname' => 'givenName', 'lastname' => null];

        $this->assertSame(
            ['email', 'username', 'firstname'],
            $this->createManagedFields()->getFields($this->createUser())
        );
    }

    public function testDomainProviderMappingAddsFields(): void
    {
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->givenIdentityProviders([]);
        $this->givenDomainOfProvider(4);
        $this->mappings[4] = ['lastname' => 'sn', 'interface_locale' => 'locale'];

        $this->assertSame(
            ['email', 'username', 'lastname', 'interface_locale'],
            $this->createManagedFields()->getFields($this->createUser())
        );
    }

    public function testFieldsOfEveryProviderAreJoined(): void
    {
        $this->domainRepository = $this->createMock(DomainRepositoryInterface::class);
        $this->givenIdentityProviders([3, 4]);
        $this->givenDomainOfProvider(4);
        $this->mappings[3] = ['firstname' => 'givenName'];
        $this->mappings[4] = ['firstname' => 'first', 'lastname' => 'sn'];

        $this->assertSame(
            ['email', 'username', 'firstname', 'lastname'],
            $this->createManagedFields()->getFields($this->createUser())
        );
    }

    public function testMissingProviderKeepsEmailAndUsername(): void
    {
        $this->givenIdentityProviders([9]);
        $this->givenNoDomain();

        $this->assertSame(['email', 'username'], $this->createManagedFields()->getFields($this->createUser()));
    }

    public function testRoleSyncedByProviderIsManaged(): void
    {
        $this->givenIdentityProviders([3, 4]);
        $this->givenNoDomain();
        $this->mappings[3] = [];
        $this->mappings[4] = [];
        $this->roleMappings[4] = $this->createRoleMapping(true);

        $this->assertTrue($this->createManagedFields()->isRoleManaged($this->createUser()));
    }

    public function testRoleThatIsNotSyncedIsNotManaged(): void
    {
        $this->givenIdentityProviders([3]);
        $this->givenNoDomain();
        $this->mappings[3] = [];
        $this->roleMappings[3] = $this->createRoleMapping(false);

        $this->assertFalse($this->createManagedFields()->isRoleManaged($this->createUser()));
    }

    public function testRoleOfUnmanagedUserIsNotManaged(): void
    {
        $this->givenIdentityProviders([]);
        $this->givenNoDomain();

        $this->assertFalse($this->createManagedFields()->isRoleManaged($this->createUser()));
    }

    /**
     * @param bool $isSynced
     * @return array<string,mixed>
     */
    private function createRoleMapping(bool $isSynced): array
    {
        return [
            Settings::ATTRIBUTE => 'groups',
            Settings::RULES => [[Settings::VALUE => 'admins', Settings::ROLE_ID => 1]],
            Settings::SYNC_ON_LOGIN => $isSynced,
        ];
    }

    /**
     * @param int[] $providerIds
     */
    private function givenIdentityProviders(array $providerIds): void
    {
        $this->identityResource->method('hasAdminUser')->willReturn($providerIds !== []);
        $this->identityResource->method('getProviderIdsByAdminUser')->with(5)->willReturn($providerIds);
    }

    /**
     * @return void
     */
    private function givenNoDomain(): void
    {
        $this->domainRepository->method('getByEmail')->willThrowException(new NoSuchEntityException(__('No domain.')));
    }

    /**
     * @param int $providerId
     */
    private function givenDomainOfProvider(int $providerId): void
    {
        $domain = $this->createStub(DomainInterface::class);
        $domain->method('getProviderId')->willReturn($providerId);
        $this->domainRepository->method('getByEmail')->with('ada@example.com')->willReturn($domain);
    }

    /**
     * @return User
     */
    private function createUser(): User
    {
        // A real user without its resource model. Set the ID field that the resource model sets.
        $user = (new ReflectionClass(User::class))->newInstanceWithoutConstructor();
        $user->setIdFieldName('user_id')->setId(5);
        $user->setData('email', 'ada@example.com');

        return $user;
    }

    /**
     * @return ManagedFields
     */
    private function createManagedFields(): ManagedFields
    {
        $providerRepository = $this->createStub(ProviderRepositoryInterface::class);
        $providerRepository->method('getById')->willReturnCallback(function (int $providerId): ProviderInterface {
            if (!isset($this->mappings[$providerId])) {
                throw new NoSuchEntityException(__('No provider.'));
            }

            $provider = $this->createStub(ProviderInterface::class);
            $provider->method('getSettings')->willReturn([
                Settings::ATTRIBUTE_MAPPING => $this->mappings[$providerId],
                Settings::ROLE_MAPPING => $this->roleMappings[$providerId] ?? [],
            ]);

            return $provider;
        });

        return new ManagedFields(
            new ManagedUser($this->identityResource, $this->domainRepository),
            $providerRepository,
            new Settings(['interface_locale' => 'Interface Locale'])
        );
    }
}
