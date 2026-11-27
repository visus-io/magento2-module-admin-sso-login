<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\SpKey;

use Magento\Framework\App\Request\Http;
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

/**
 * Integration tests of the SpKey MassStatus and MassDelete controllers.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class MassStatusTest extends AbstractBackendController
{
    private const string ERROR = 'These identity providers sign authentication requests: Okta. Keep an active '
        . 'service provider key that has not expired, or turn off &quot;Sign Authentication Requests&quot; for them '
        . 'first.';

    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::sp_key_save';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/spkey/massStatus';

    /**
     * @var string
     */
    protected $httpMethod = Http::METHOD_POST;

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, as: 'first'),
        DataFixture(ServiceProviderKey::class, as: 'second'),
        DataFixture(Provider::class, ['code' => 'okta', 'settings' => ['sign_authn_request' => true]]),
    ]
    public function testDeactivatingAllActiveKeysIsRejectedWhileProviderSigns(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $first = $fixtures->get('first');
        $second = $fixtures->get('second');

        $this->massAction($this->uri, [(int)$first->getKeyId(), (int)$second->getKeyId()], ['status' => '0']);

        $this->assertSessionMessages($this->equalTo([self::ERROR]), MessageInterface::TYPE_ERROR);
        $this->assertCount(
            2,
            $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)->getActiveList()
        );
    }

    // The provider save needs an active key, so a fixture deactivates the keys after the save.
    #[
        DataFixture(ServiceProviderKey::class),
        DataFixture(Provider::class, ['code' => 'okta', 'settings' => ['sign_authn_request' => true]]),
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, ['is_active' => false], 'key'),
    ]
    public function testActivatingKeysIsNotChecked(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');

        $this->massAction($this->uri, [(int)$key->getKeyId()], ['status' => '1']);

        $this->assertSessionMessages(
            $this->equalTo(['You updated 1 record(s).']),
            MessageInterface::TYPE_SUCCESS
        );
    }

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, as: 'key'),
        DataFixture(ServiceProviderKey::class, ['expires_in' => -86400]),
    ]
    public function testDeactivatingLastSigningKeyWarnsThatTheActiveKeysHaveExpired(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');

        $this->massAction($this->uri, [(int)$key->getKeyId()], ['status' => '0']);

        $this->assertSessionMessages(
            $this->equalTo([
                'Every active service provider key has expired. The providers cannot sign requests. Generate a new'
                . ' key, and give its certificate to the identity providers.',
            ]),
            MessageInterface::TYPE_WARNING
        );
    }

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, as: 'key'),
        DataFixture(Provider::class, ['code' => 'okta', 'settings' => ['sign_authn_request' => true]]),
    ]
    public function testMassDeleteOfAllActiveKeysIsRejectedWhileProviderSigns(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');

        $this->massAction('backend/visus_sso/spkey/massDelete', [(int)$key->getKeyId()]);

        $this->assertSessionMessages($this->equalTo([self::ERROR]), MessageInterface::TYPE_ERROR);
        $this->assertCount(
            1,
            $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)->getActiveList()
        );
    }

    #[DataFixture(ServiceProviderKey::class, as: 'key')]
    public function testMassStatusWithWrongPasswordChangesNothing(): void
    {
        $keyId = (int)DataFixtureStorageManager::getStorage()->get('key')->getKeyId();

        $this->massAction($this->uri, [$keyId], ['status' => '0', 'current_password' => 'wrong']);

        $this->assertTrue(
            $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class)->getById($keyId)->isActive()
        );
    }

    /**
     * Post a grid mass action for the selected keys.
     *
     * @param string $uri
     * @param int[] $keyIds
     * @param array<string,string> $params
     */
    private function massAction(string $uri, array $keyIds, array $params = []): void
    {
        $this->getRequest()->setMethod(Http::METHOD_POST)->setParams([
            'namespace' => 'visus_admin_sso_sp_key_listing',
            'selected' => $keyIds,
        ] + $params + ['current_password' => Bootstrap::ADMIN_PASSWORD]);

        $this->dispatch($uri);
    }
}
