<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Model;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\LoginLogInterfaceFactory;
use Visus\AdminSsoLogin\Api\DomainLogRepositoryInterface;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Api\LoginLogRepositoryInterface;
use Visus\AdminSsoLogin\Api\ProviderLogRepositoryInterface;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyLogRepositoryInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Test\Fixture\DeactivateServiceProviderKeys;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;

/**
 * Integration tests of the repository methods that list entities from the database.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class RepositoryListTest extends TestCase
{
    #[
        DataFixture(Provider::class, ['code' => 'listed'], 'provider'),
        DataFixture(Provider::class, ['code' => 'other']),
    ]
    public function testProviderListAppliesTheCriteria(): void
    {
        $result = Bootstrap::getObjectManager()->get(ProviderRepositoryInterface::class)
            ->getList($this->criteria('code', 'listed'));

        $this->assertSame(1, $result->getTotalCount());
        $this->assertSame(
            [(int)DataFixtureStorageManager::getStorage()->get('provider')->getProviderId()],
            array_values(array_map(static fn ($provider): int => (int)$provider->getProviderId(), $result->getItems()))
        );
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'listed.example.org']),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'other.example.org']),
    ]
    public function testDomainListAppliesTheCriteria(): void
    {
        $result = Bootstrap::getObjectManager()->get(DomainRepositoryInterface::class)
            ->getList($this->criteria('domain', 'listed.example.org'));

        $this->assertSame(1, $result->getTotalCount());
        $this->assertSame(
            ['listed.example.org'],
            array_values(array_map(static fn ($domain): string => $domain->getDomain(), $result->getItems()))
        );
    }

    #[DataFixture(Provider::class, as: 'provider')]
    public function testLoginLogListAppliesTheCriteria(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $repository = $objectManager->get(LoginLogRepositoryInterface::class);
        $providerId = (int)DataFixtureStorageManager::getStorage()->get('provider')->getProviderId();
        foreach (['listed@idp.example.org', 'other@idp.example.org'] as $email) {
            $repository->save(
                $objectManager->create(LoginLogInterfaceFactory::class)->create()
                    ->setProviderId($providerId)
                    ->setEmail($email)
                    ->setStatus('failure')
            );
        }

        $result = $repository->getList($this->criteria('email', 'listed@idp.example.org'));

        $this->assertSame(1, $result->getTotalCount());
        $this->assertSame(
            ['listed@idp.example.org'],
            array_values(array_map(static fn ($entry): ?string => $entry->getEmail(), $result->getItems()))
        );
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'domain'),
        DataFixture(ServiceProviderKey::class, as: 'key'),
    ]
    public function testChangeLogListsApplyTheCriteria(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $fixtures = DataFixtureStorageManager::getStorage();
        $lists = [
            ProviderLogRepositoryInterface::class
                => ['provider_id', $fixtures->get('provider')->getProviderId(), 'is_active'],
            DomainLogRepositoryInterface::class
                => ['domain_id', $fixtures->get('domain')->getDomainId(), 'provider_id'],
            ServiceProviderKeyLogRepositoryInterface::class
                => ['key_id', $fixtures->get('key')->getKeyId(), 'is_active'],
        ];

        foreach ($lists as $repositoryInterface => [$idField, $id, $loggedField]) {
            $criteria = $objectManager->create(SearchCriteriaBuilder::class)
                ->addFilter($idField, $id)
                ->addFilter('field', $loggedField)
                ->create();

            $result = $objectManager->get($repositoryInterface)->getList($criteria);

            $this->assertSame(1, $result->getTotalCount(), $repositoryInterface);
            $this->assertCount(1, $result->getItems(), $repositoryInterface);
        }
    }

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, as: 'older'),
        DataFixture(ServiceProviderKey::class, ['expires_in' => -60], 'expired'),
        DataFixture(ServiceProviderKey::class, ['is_active' => false]),
        DataFixture(ServiceProviderKey::class, as: 'newer'),
    ]
    public function testKeyListsReturnActiveKeysNewestFirstAndSigningKeysUnexpired(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $repository = Bootstrap::getObjectManager()->get(ServiceProviderKeyRepositoryInterface::class);
        $ids = static fn (array $keys): array => array_map(static fn ($key): int => (int)$key->getKeyId(), $keys);
        $older = (int)$fixtures->get('older')->getKeyId();
        $expired = (int)$fixtures->get('expired')->getKeyId();
        $newer = (int)$fixtures->get('newer')->getKeyId();

        $this->assertSame([$newer, $expired, $older], $ids($repository->getActiveList()));
        $this->assertSame([$newer, $older], $ids($repository->getSigningList()));
    }

    /**
     * Build criteria that filter one field.
     *
     * @param string $field
     * @param mixed $value
     */
    private function criteria(string $field, mixed $value): SearchCriteriaInterface
    {
        return Bootstrap::getObjectManager()->create(SearchCriteriaBuilder::class)
            ->addFilter($field, $value)
            ->create();
    }
}
