<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\SpKey;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Controller\Adminhtml\SpKey\Save;
use Visus\AdminSsoLogin\Test\Fixture\DeactivateServiceProviderKeys;
use Visus\AdminSsoLogin\Test\Fixture\KeyPair;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class SaveTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::sp_key_save';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/spkey/save';

    /**
     * @var string
     */
    protected $httpMethod = Http::METHOD_POST;

    public function testSaveStoresPastedKeyPair(): void
    {
        [$certificate, $privateKey] = KeyPair::create('sp.example.com');

        $this->post(['x509_cert' => $certificate, 'private_key' => $privateKey, 'is_active' => '1']);

        $this->assertRedirect($this->stringContains('visus_sso/spkey/index'));

        $key = $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)->getActiveList()[0];
        $this->assertSame(trim($certificate), trim((string)$key->getX509Cert()));
        $this->assertSame(trim($privateKey), trim((string)$key->getPrivateKey()));
        $this->assertSame(
            gmdate('Y-m-d H:i:s', openssl_x509_parse($certificate)['validTo_time_t']),
            $key->getExpiresAt()
        );
    }

    public function testMismatchedPairIsRejectedAndPrivateKeyIsNotKept(): void
    {
        [$certificate] = KeyPair::create('sp.example.com');
        [, $otherKey] = KeyPair::create('other.example.com');

        $this->post(['x509_cert' => $certificate, 'private_key' => $otherKey, 'is_active' => '1']);

        $this->assertRedirect($this->stringContains('visus_sso/spkey/new'));
        $this->assertSessionMessages(
            $this->equalTo(['The private key does not belong to the certificate.']),
            MessageInterface::TYPE_ERROR
        );
        $persisted = $this->_objectManager->get(DataPersistorInterface::class)->get(Save::DATA_PERSISTOR_KEY);
        $this->assertArrayNotHasKey('private_key', $persisted);
    }

    public function testEcKeyPairIsRejected(): void
    {
        [$certificate, $privateKey] = KeyPair::create('sp.example.com', ec: true);

        $this->post(['x509_cert' => $certificate, 'private_key' => $privateKey, 'is_active' => '1']);

        $this->assertRedirect($this->stringContains('visus_sso/spkey/new'));
        $this->assertSessionMessages(
            $this->equalTo(['The private key must be an RSA key of at least 2048 bits.']),
            MessageInterface::TYPE_ERROR
        );
        $repository = $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class);
        $this->assertSame([], $repository->getActiveList());
    }

    #[DataFixture(ServiceProviderKey::class, as: 'key')]
    public function testSaveOfExistingKeyChangesOnlyStatus(): void
    {
        $key = $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)
            ->getById((int)DataFixtureStorageManager::getStorage()->get('key')->getKeyId());
        $certificate = $key->getX509Cert();
        $privateKey = (string)$key->getPrivateKey();
        [$otherCertificate, $otherKey] = KeyPair::create('other.example.com');

        $this->post([
            'key_id' => $key->getKeyId(),
            'x509_cert' => $otherCertificate,
            'private_key' => $otherKey,
            'is_active' => '0',
        ]);

        $saved = $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)
            ->getById((int)$key->getKeyId());
        $this->assertFalse($saved->isActive());
        $this->assertSame($certificate, $saved->getX509Cert());
        $this->assertSame(trim($privateKey), trim((string)$saved->getPrivateKey()));
    }

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, as: 'key'),
        DataFixture(Provider::class, ['code' => 'okta', 'settings' => ['sign_authn_request' => true]]),
    ]
    public function testDeactivatingLastKeyIsRejectedWhileProviderSigns(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');

        $this->post(['key_id' => $key->getKeyId(), 'is_active' => '0']);

        $this->assertRedirect($this->stringContains('key_id/' . $key->getKeyId()));
        $this->assertSessionMessages(
            $this->equalTo([
                'These identity providers sign authentication requests: Okta. Keep an active service provider key '
                . 'that has not expired, or turn off &quot;Sign Authentication Requests&quot; for them first.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $saved = $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)
            ->getById((int)$key->getKeyId());
        $this->assertTrue($saved->isActive());
    }

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, as: 'key'),
        DataFixture(Provider::class, ['code' => 'okta', 'settings' => ['sign_authn_request' => true]]),
        DataFixture(ServiceProviderKey::class, ['expires_in' => -86400]),
    ]
    public function testDeactivatingLastSigningKeyIsRejectedWhileAnExpiredKeyStaysActive(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');

        $this->post(['key_id' => $key->getKeyId(), 'is_active' => '0']);

        $this->assertSessionMessages(
            $this->equalTo([
                'These identity providers sign authentication requests: Okta. Keep an active service provider key '
                . 'that has not expired, or turn off &quot;Sign Authentication Requests&quot; for them first.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $saved = $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)
            ->getById((int)$key->getKeyId());
        $this->assertTrue($saved->isActive());
    }

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, as: 'key'),
        DataFixture(ServiceProviderKey::class),
        DataFixture(Provider::class, ['code' => 'okta', 'settings' => ['sign_authn_request' => true]]),
    ]
    public function testDeactivatingKeyIsAllowedWhileAnotherStaysActive(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');

        $this->post(['key_id' => $key->getKeyId(), 'is_active' => '0']);

        $saved = $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)
            ->getById((int)$key->getKeyId());
        $this->assertFalse($saved->isActive());
    }

    #[DataFixture(ServiceProviderKey::class, as: 'key')]
    public function testSaveWithWrongPasswordKeepsStatusAndDoesNotKeepThePassword(): void
    {
        $keyId = (int)DataFixtureStorageManager::getStorage()->get('key')->getKeyId();

        $this->post(['key_id' => $keyId, 'is_active' => '0', 'current_password' => 'wrong']);

        $this->assertRedirect($this->stringContains('key_id/' . $keyId));
        $this->assertTrue(
            $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)->getById($keyId)->isActive()
        );
        $persisted = $this->_objectManager->get(DataPersistorInterface::class)->get(Save::DATA_PERSISTOR_KEY);
        $this->assertArrayNotHasKey('current_password', $persisted);
    }

    /**
     * Post the form to the controller.
     *
     * @param array<string,mixed> $data
     */
    private function post(array $data): void
    {
        $data += ['current_password' => Bootstrap::ADMIN_PASSWORD];
        $this->getRequest()->setMethod(Http::METHOD_POST)->setPostValue($data);

        $this->dispatch($this->uri);
    }
}
