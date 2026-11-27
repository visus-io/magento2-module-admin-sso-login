<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain as DomainResource;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;

/**
 * Integration tests of the rows that the audit triggers write to the change logs.
 *
 * The tests change the tables with SQL, so that only the triggers write to the logs.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class AuditTriggersTest extends TestCase
{
    /**
     * @var AdapterInterface
     */
    private AdapterInterface $connection;

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
    }

    #[DataFixture(Provider::class, as: 'provider')]
    public function testProviderInsertLogsEachColumnThatHasAValue(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $rows = $this->fetchLog('visus_admin_sso_provider_log', ['provider_id = ?' => $provider->getProviderId()]);

        // The fixture leaves the NameID format and the default role empty.
        $this->assertSame(
            ['auto_provision', 'idp_entity_id', 'idp_sso_url', 'idp_x509_cert', 'is_active', 'settings'],
            array_keys($rows)
        );
        foreach ($rows as $row) {
            $this->assertSame('insert', $row['action']);
            $this->assertSame($provider->getCode(), $row['provider_code']);
            $this->assertNull($row['old_value']);
        }
        $this->assertSame($provider->getIdpSsoUrl(), $rows['idp_sso_url']['new_value']);
        $this->assertNotEmpty($rows['idp_sso_url']['db_user']);
    }

    #[DataFixture(Provider::class, as: 'provider')]
    public function testProviderUpdateLogsOnlyTheChangedColumn(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');
        $where = ['provider_id = ?' => $provider->getProviderId()];

        $this->connection->update(
            $this->connection->getTableName('visus_admin_sso_provider'),
            [
                'idp_sso_url' => 'https://changed.example.com/sso',
                'idp_entity_id' => $provider->getIdpEntityId(),
                'name' => 'Not audited',
            ],
            $where
        );

        $rows = $this->fetchLog('visus_admin_sso_provider_log', $where + ['action = ?' => 'update']);
        $this->assertSame(['idp_sso_url'], array_keys($rows));
        $this->assertSame($provider->getIdpSsoUrl(), $rows['idp_sso_url']['old_value']);
        $this->assertSame('https://changed.example.com/sso', $rows['idp_sso_url']['new_value']);
    }

    #[DataFixture(Provider::class, as: 'provider')]
    public function testProviderDeleteLogsTheLostValuesWithoutReferencingTheDeletedRow(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->connection->delete(
            $this->connection->getTableName('visus_admin_sso_provider'),
            ['provider_id = ?' => $provider->getProviderId()]
        );

        $rows = $this->fetchLog(
            'visus_admin_sso_provider_log',
            ['provider_id IS NULL' => null, 'provider_code = ?' => $provider->getCode(), 'action = ?' => 'delete']
        );
        $this->assertSame(
            ['auto_provision', 'idp_entity_id', 'idp_sso_url', 'idp_x509_cert', 'is_active', 'settings'],
            array_keys($rows)
        );
        $this->assertSame($provider->getIdpX509Cert(), $rows['idp_x509_cert']['old_value']);
        $this->assertNull($rows['idp_x509_cert']['new_value']);
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'domain'),
    ]
    public function testDomainInsertLogsTheDomainAndItsProvider(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $domain = $fixtures->get('domain');

        $rows = $this->fetchLog(
            'visus_admin_sso_domain_log',
            ['domain_id = ?' => $domain->getDomainId(), 'action = ?' => 'insert']
        );

        $this->assertSame(['domain', 'is_verified', 'provider_id'], array_keys($rows));
        $this->assertSame($domain->getDomain(), $rows['domain']['new_value']);
        $this->assertSame('0', $rows['is_verified']['new_value']);
        $this->assertSame((string)$fixtures->get('provider')->getProviderId(), $rows['provider_id']['new_value']);
        $this->assertSame('insert', $rows['provider_id']['action']);
    }

    #[
        DataFixture(Provider::class, as: 'old'),
        DataFixture(Provider::class, as: 'new'),
        // An unverified domain, so the fixture writes no update of the verification.
        DataFixture(Domain::class, ['provider_id' => '$old.provider_id$', 'is_verified' => false], 'domain'),
    ]
    public function testDomainUpdateLogsAProviderChangeUnderTheNewDomain(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $domain = $fixtures->get('domain');
        $where = ['domain_id = ?' => $domain->getDomainId()];

        $this->connection->update(
            $this->connection->getTableName('visus_admin_sso_domain'),
            ['domain' => 'renamed.example.org', 'provider_id' => $fixtures->get('new')->getProviderId()],
            $where
        );

        $rows = $this->fetchLog('visus_admin_sso_domain_log', $where + ['action = ?' => 'update']);
        $this->assertSame(['domain', 'provider_id'], array_keys($rows));
        $this->assertSame('renamed.example.org', $rows['provider_id']['domain']);
        $this->assertSame((string)$fixtures->get('old')->getProviderId(), $rows['provider_id']['old_value']);
        $this->assertSame((string)$fixtures->get('new')->getProviderId(), $rows['provider_id']['new_value']);
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'domain'),
    ]
    public function testDomainDeleteLogsTheDomainWithoutReferencingTheDeletedRow(): void
    {
        $domain = DataFixtureStorageManager::getStorage()->get('domain');

        $this->connection->delete(
            $this->connection->getTableName('visus_admin_sso_domain'),
            ['domain_id = ?' => $domain->getDomainId()]
        );

        $rows = $this->fetchLog(
            'visus_admin_sso_domain_log',
            ['domain_id IS NULL' => null, 'domain = ?' => $domain->getDomain(), 'action = ?' => 'delete']
        );
        $this->assertSame(['domain', 'is_verified', 'provider_id'], array_keys($rows));
        $this->assertSame($domain->getDomain(), $rows['domain']['old_value']);
        $this->assertNull($rows['domain']['new_value']);
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'is_verified' => false], 'domain'),
    ]
    public function testDomainVerificationChangeIsLoggedWithoutTheKey(): void
    {
        $domain = DataFixtureStorageManager::getStorage()->get('domain');
        $where = ['domain_id = ?' => $domain->getDomainId()];

        Bootstrap::getObjectManager()->get(DomainResource::class)->markVerified(
            (int)$domain->getDomainId(),
            (string)$domain->getDomain(),
            (string)$domain->getVerificationKey()
        );

        $rows = $this->fetchLog('visus_admin_sso_domain_log', $where + ['action = ?' => 'update']);
        $this->assertSame(['is_verified'], array_keys($rows));
        $this->assertSame('0', $rows['is_verified']['old_value']);
        $this->assertSame('1', $rows['is_verified']['new_value']);
    }

    #[DataFixture(ServiceProviderKey::class, as: 'key')]
    public function testSpKeyExpiryChangeIsLogged(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');
        $where = ['key_id = ?' => $key->getKeyId()];

        $this->connection->update(
            $this->connection->getTableName('visus_admin_sso_sp_key'),
            ['expires_at' => '2030-01-01 00:00:00'],
            $where
        );

        $rows = $this->fetchLog('visus_admin_sso_sp_key_log', $where + ['action = ?' => 'update']);
        $this->assertSame(['expires_at'], array_keys($rows));
        $this->assertSame('2030-01-01 00:00:00', $rows['expires_at']['new_value']);
        $this->assertSame((int)$key->getKeyId(), (int)$rows['expires_at']['key_number']);
    }

    #[DataFixture(ServiceProviderKey::class, as: 'key')]
    public function testSpKeyPrivateKeyChangeIsLoggedOnlyAsADigest(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');
        $where = ['key_id = ?' => $key->getKeyId()];
        $table = $this->connection->getTableName('visus_admin_sso_sp_key');
        $oldValue = (string)$this->connection->fetchOne(
            $this->connection->select()->from($table, 'private_key')->where('key_id = ?', $key->getKeyId())
        );

        $this->connection->update($table, ['private_key' => 'replaced'], $where);

        $rows = $this->fetchLog('visus_admin_sso_sp_key_log', $where + ['action = ?' => 'update']);
        $this->assertSame(['private_key'], array_keys($rows));
        $this->assertSame(hash('sha256', $oldValue), $rows['private_key']['old_value']);
        $this->assertSame(hash('sha256', 'replaced'), $rows['private_key']['new_value']);
    }

    /**
     * Fetch the log rows that match the conditions, with the logged column as the key.
     *
     * @param string $table
     * @param array<string,mixed> $conditions
     * @return array<string,array<string,mixed>>
     */
    private function fetchLog(string $table, array $conditions): array
    {
        $select = $this->connection->select()
            ->from($this->connection->getTableName($table))
            ->order('field');
        foreach ($conditions as $condition => $value) {
            $value === null ? $select->where($condition) : $select->where($condition, $value);
        }

        $rows = [];
        foreach ($this->connection->fetchAll($select) as $row) {
            $this->assertArrayNotHasKey($row['field'], $rows, 'The ' . $row['field'] . ' column is logged twice.');
            $rows[$row['field']] = $row;
        }

        return $rows;
    }
}
