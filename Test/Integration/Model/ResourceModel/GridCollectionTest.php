<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Model\ResourceModel;

use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\UiComponent\DataProvider\CollectionFactory;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\User\Test\Fixture\User as UserFixture;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\LoginLogInterfaceFactory;
use Visus\AdminSsoLogin\Api\LoginLogRepositoryInterface;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;

/**
 * Integration tests of the collections behind the admin log grids.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class GridCollectionTest extends TestCase
{
    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(UserFixture::class, ['email' => 'admin.user@example.org'], 'user'),
    ]
    public function testLoginLogJoinsTheAdminEmailAndFiltersEitherEmailColumn(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $providerId = (int)$fixtures->get('provider')->getProviderId();
        $userId = (int)$fixtures->get('user')->getId();
        $this->saveLoginLog($providerId, $userId, 'reported@idp.example.org');
        $this->saveLoginLog($providerId, null, 'stranger@idp.example.org');

        // Both tables have an email column, so a filter without the table name is ambiguous.
        $byEmail = $this->getCollection('visus_admin_sso_login_log_listing_data_source')
            ->addFieldToFilter('email', 'reported@idp.example.org');
        $byAdminEmail = $this->getCollection('visus_admin_sso_login_log_listing_data_source')
            ->addFieldToFilter('admin_email', 'admin.user@example.org');

        foreach ([$byEmail, $byAdminEmail] as $collection) {
            $items = array_values($collection->getItems());
            $this->assertCount(1, $items);
            $this->assertSame('reported@idp.example.org', $items[0]->getData('email'));
            $this->assertSame('admin.user@example.org', $items[0]->getData('admin_email'));
        }
    }

    #[DataFixture(Provider::class, as: 'provider')]
    public function testProviderLogShowsTheCertificateSummary(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $item = $this->getLogItem(
            'visus_admin_sso_provider_log_listing_data_source',
            ['provider_id' => $provider->getProviderId(), 'field' => 'idp_x509_cert']
        );

        $this->assertNull($item->getData('old_value'));
        $this->assertStringStartsWith('SHA-256 ', (string)$item->getData('new_value'));
        $this->assertStringNotContainsString('BEGIN CERTIFICATE', (string)$item->getData('new_value'));
    }

    #[
        DataFixture(Provider::class, ['name' => 'Okta Workforce'], 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'domain'),
    ]
    public function testDomainLogShowsTheProviderName(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $providerId = (int)$fixtures->get('provider')->getProviderId();

        $item = $this->getLogItem(
            'visus_admin_sso_domain_log_listing_data_source',
            ['domain_id' => $fixtures->get('domain')->getDomainId(), 'field' => 'provider_id']
        );

        $this->assertSame(sprintf('Okta Workforce (ID %d)', $providerId), $item->getData('new_value'));
    }

    #[DataFixture(ServiceProviderKey::class, as: 'key')]
    public function testSpKeyLogShowsTheStatusAndTheCertificateSummary(): void
    {
        $keyId = DataFixtureStorageManager::getStorage()->get('key')->getKeyId();

        $status = $this->getLogItem(
            'visus_admin_sso_sp_key_log_listing_data_source',
            ['key_id' => $keyId, 'field' => 'is_active']
        );
        $certificate = $this->getLogItem(
            'visus_admin_sso_sp_key_log_listing_data_source',
            ['key_id' => $keyId, 'field' => 'x509_cert']
        );

        $this->assertSame('Yes', $status->getData('new_value'));
        $this->assertStringStartsWith('SHA-256 ', (string)$certificate->getData('new_value'));
    }

    /**
     * Get the collection of a grid data source.
     *
     * @param string $dataSource
     */
    private function getCollection(string $dataSource): AbstractDb
    {
        return Bootstrap::getObjectManager()->create(CollectionFactory::class)->getReport($dataSource);
    }

    /**
     * Get the one log entry of a grid that matches the filters.
     *
     * @param string $dataSource
     * @param array<string,mixed> $filters
     */
    private function getLogItem(string $dataSource, array $filters): DataObject
    {
        $collection = $this->getCollection($dataSource);
        foreach ($filters as $field => $value) {
            $collection->addFieldToFilter($field, $value);
        }

        $items = array_values($collection->getItems());
        $this->assertCount(1, $items);

        return $items[0];
    }

    /**
     * Save a successful login.
     *
     * @param int $providerId
     * @param int|null $adminUserId
     * @param string $email
     */
    private function saveLoginLog(int $providerId, ?int $adminUserId, string $email): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->get(LoginLogRepositoryInterface::class)->save(
            $objectManager->create(LoginLogInterfaceFactory::class)->create()
                ->setProviderId($providerId)
                ->setAdminUserId($adminUserId)
                ->setEmail($email)
                ->setStatus('success')
        );
    }
}
