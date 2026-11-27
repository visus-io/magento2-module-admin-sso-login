<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\SpKey;

use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;

/**
 * The admin pages never send a private key, as plain text or encrypted.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
#[DataFixture(ServiceProviderKey::class, as: 'key')]
class PrivateKeyExposureTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::sp_key';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/spkey/index';

    /**
     * @var string
     */
    private string $privateKey;

    /**
     * @var string
     */
    private string $encryptedKey;

    /**
     * @var ServiceProviderKeyInterface
     */
    private ServiceProviderKeyInterface $key;

    /**
     * @var string The SHA-256 fingerprint that the pages show for the certificate
     */
    private string $fingerprint;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->key = DataFixtureStorageManager::getStorage()->get('key');
        $this->privateKey = (string)$this->key->getPrivateKey();
        $certificate = (string)$this->key->getX509Cert();
        $this->fingerprint = 'SHA-256 '
            . implode(':', str_split(strtoupper(openssl_x509_fingerprint($certificate, 'sha256')), 2));
        $connection = $this->_objectManager->get(ResourceConnection::class)->getConnection();
        $this->encryptedKey = (string)$connection->fetchOne(
            $connection->select()
                ->from($connection->getTableName('visus_admin_sso_sp_key'), ['private_key'])
                ->where('key_id = ?', $this->key->getKeyId())
        );
    }

    public function testEditPageDoesNotContainPrivateKey(): void
    {
        $this->dispatch('backend/visus_sso/spkey/edit/key_id/' . $this->key->getKeyId());

        $this->assertNoPrivateKey($this->getResponse()->getBody());
        $this->assertStringContainsString($this->fingerprint, $this->getResponse()->getBody());
    }

    public function testGridDataDoesNotContainPrivateKey(): void
    {
        $this->getRequest()->setParams(['namespace' => 'visus_admin_sso_sp_key_listing', 'isAjax' => 'true']);

        $this->dispatch('backend/mui/index/render');

        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString($this->fingerprint, $body);
        $this->assertStringNotContainsString('CN=sp.example.com', $body);
        $this->assertStringNotContainsString('BEGIN CERTIFICATE', $body);
        $this->assertNoPrivateKey($body);
    }

    public function testCertificateDownloadDoesNotContainPrivateKey(): void
    {
        $this->dispatch('backend/visus_sso/spkey/downloadcertificate/key_id/' . $this->key->getKeyId());

        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString('BEGIN CERTIFICATE', $body);
        $this->assertNoPrivateKey($body);
    }

    /**
     * Assert that a response contains neither the private key nor its encrypted value.
     *
     * @param string $body
     */
    private function assertNoPrivateKey(string $body): void
    {
        $this->assertNotSame('', $this->encryptedKey);
        $this->assertStringNotContainsString('PRIVATE KEY', $body);
        $this->assertStringNotContainsString($this->encryptedKey, $body);
        $this->assertStringNotContainsString(json_encode($this->encryptedKey), $body);
    }
}
