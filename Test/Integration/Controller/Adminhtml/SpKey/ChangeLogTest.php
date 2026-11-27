<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\SpKey;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;

/**
 * Integration tests of the service provider key change log that the database triggers write.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class ChangeLogTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::sp_key_save';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/spkey/generate';

    /**
     * @var string
     */
    protected $httpMethod = Http::METHOD_POST;

    public function testGenerationLogsTheKeyAndTheAdminWithoutThePrivateKey(): void
    {
        $this->getRequest()->setMethod(Http::METHOD_POST)->setParam('current_password', Bootstrap::ADMIN_PASSWORD);
        $this->dispatch($this->uri);

        $key = $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)->getActiveList()[0];
        $keyId = (int)$key->getKeyId();

        $rows = $this->fetchLog($keyId);

        $this->assertSame(['expires_at', 'is_active', 'private_key', 'x509_cert'], array_keys($rows));

        foreach ($rows as $row) {
            $this->assertSame('insert', $row['action']);
            $this->assertSame($keyId, (int)$row['key_id']);
            $this->assertNotEmpty($row['admin_email']);
        }

        $this->assertSame($key->getX509Cert(), $rows['x509_cert']['new_value']);
        $this->assertSame(hash('sha256', (string)$key->getData('private_key')), $rows['private_key']['new_value']);
        $this->assertStringNotContainsString('PRIVATE KEY', (string)$rows['private_key']['new_value']);
    }

    #[DataFixture(ServiceProviderKey::class, as: 'key')]
    public function testDeactivationIsLoggedWithTheAdmin(): void
    {
        $keyId = (int)DataFixtureStorageManager::getStorage()->get('key')->getKeyId();

        $this->getRequest()->setMethod(Http::METHOD_POST)->setPostValue([
            'key_id' => $keyId,
            'is_active' => '0',
            'current_password' => Bootstrap::ADMIN_PASSWORD,
        ]);
        $this->dispatch('backend/visus_sso/spkey/save');

        $row = $this->fetchLog($keyId, null, 'update')['is_active'] ?? [];
        $this->assertSame('1', $row['old_value'] ?? null);
        $this->assertSame('0', $row['new_value'] ?? null);
        $this->assertNotEmpty($row['admin_email'] ?? null);
    }

    #[DataFixture(ServiceProviderKey::class, ['is_active' => false], 'key')]
    public function testDeletionKeepsTheKeyNumberAndOnlyTheDigestOfThePrivateKey(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');
        $keyId = (int)$key->getKeyId();

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParams([
            'key_id' => $keyId,
            'current_password' => Bootstrap::ADMIN_PASSWORD,
        ]);
        $this->dispatch('backend/visus_sso/spkey/delete');

        $deleted = $this->fetchLog(null, $keyId, 'delete');
        $this->assertSame(['expires_at', 'is_active', 'private_key', 'x509_cert'], array_keys($deleted));
        $this->assertSame($key->getX509Cert(), $deleted['x509_cert']['old_value']);
        $this->assertSame(hash('sha256', (string)$key->getData('private_key')), $deleted['private_key']['old_value']);
        $this->assertNotEmpty($deleted['x509_cert']['admin_email']);
    }

    /**
     * Get the log rows of a key, with the field as the key.
     *
     * @param int|null $keyId The key_id column, or null for the rows of a deleted key
     * @param int|null $keyNumber
     * @param string|null $action
     * @return array<string,array<string,mixed>>
     */
    private function fetchLog(?int $keyId, ?int $keyNumber = null, ?string $action = null): array
    {
        $connection = $this->_objectManager->get(ResourceConnection::class)->getConnection();
        $select = $connection->select()
            ->from($connection->getTableName('visus_admin_sso_sp_key_log'))
            ->order('field');
        $keyId === null ? $select->where('key_id IS NULL') : $select->where('key_id = ?', $keyId);
        if ($keyNumber !== null) {
            $select->where('key_number = ?', $keyNumber);
        }

        if ($action !== null) {
            $select->where('action = ?', $action);
        }

        $rows = [];
        foreach ($connection->fetchAll($select) as $row) {
            $rows[$row['field']] = $row;
        }

        return $rows;
    }
}
