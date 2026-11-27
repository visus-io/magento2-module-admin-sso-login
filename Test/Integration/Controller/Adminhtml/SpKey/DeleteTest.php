<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\SpKey;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Test\Fixture\DeactivateServiceProviderKeys;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class DeleteTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::sp_key_delete';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/spkey/delete';

    /**
     * @var string
     */
    protected $httpMethod = Http::METHOD_POST;

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, as: 'key'),
        DataFixture(Provider::class, ['code' => 'okta', 'settings' => ['sign_authn_request' => true]]),
    ]
    public function testDeletingLastKeyIsRejectedWhileProviderSigns(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');

        $this->delete((int)$key->getKeyId());

        $this->assertSessionMessages(
            $this->equalTo([
                'These identity providers sign authentication requests: Okta. Keep an active service provider key '
                . 'that has not expired, or turn off &quot;Sign Authentication Requests&quot; for them first.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $this->assertTrue(
            $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)
                ->getById((int)$key->getKeyId())
                ->isActive()
        );
    }

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class),
        DataFixture(Provider::class, ['code' => 'okta', 'settings' => ['sign_authn_request' => true]]),
        DataFixture(ServiceProviderKey::class, ['expires_in' => -86400], 'expired'),
    ]
    public function testDeletingExpiredKeyIsAllowedWhileProviderSigns(): void
    {
        $expired = DataFixtureStorageManager::getStorage()->get('expired');

        $this->delete((int)$expired->getKeyId());

        $this->assertSessionMessages(
            $this->equalTo(['You deleted the service provider key.']),
            MessageInterface::TYPE_SUCCESS
        );
        $this->assertSessionMessages($this->isEmpty(), MessageInterface::TYPE_ERROR);
        $this->assertSessionMessages($this->isEmpty(), MessageInterface::TYPE_WARNING);
    }

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, as: 'key'),
        DataFixture(Provider::class),
    ]
    public function testDeletingLastKeyIsAllowedWhenNoProviderSigns(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');

        $this->delete((int)$key->getKeyId());

        $this->assertSessionMessages(
            $this->equalTo([
                'No service provider key is active. The providers cannot sign requests or decrypt assertions.',
            ]),
            MessageInterface::TYPE_WARNING
        );
        $this->expectException(NoSuchEntityException::class);

        $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)->getById((int)$key->getKeyId());
    }

    #[DataFixture(ServiceProviderKey::class, ['is_active' => false], 'key')]
    public function testDeleteWithWrongPasswordKeepsKey(): void
    {
        $keyId = (int)DataFixtureStorageManager::getStorage()->get('key')->getKeyId();

        $this->delete($keyId, 'wrong');

        $this->assertRedirect($this->stringContains('key_id/' . $keyId));
        $this->assertSame(
            $keyId,
            (int)$this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)
                ->getById($keyId)
                ->getKeyId()
        );
    }

    #[
        DataFixture(ServiceProviderKey::class, ['is_active' => false], 'first'),
        DataFixture(ServiceProviderKey::class, ['is_active' => false], 'second'),
    ]
    public function testMassDeleteWithoutPasswordKeepsKeys(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $keyIds = [(int)$fixtures->get('first')->getKeyId(), (int)$fixtures->get('second')->getKeyId()];

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParams([
            'namespace' => 'visus_admin_sso_sp_key_listing',
            'selected' => $keyIds,
        ]);
        $this->dispatch('backend/visus_sso/spkey/massDelete');

        $repository = $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class);
        foreach ($keyIds as $keyId) {
            $this->assertSame($keyId, (int)$repository->getById($keyId)->getKeyId());
        }
    }

    /**
     * Post the delete request to the controller.
     *
     * @param int $keyId
     * @param string $password The current password of the admin user
     */
    private function delete(int $keyId, string $password = Bootstrap::ADMIN_PASSWORD): void
    {
        $this->getRequest()->setMethod(Http::METHOD_POST)->setParams([
            'key_id' => $keyId,
            'current_password' => $password,
        ]);

        $this->dispatch($this->uri);
    }
}
