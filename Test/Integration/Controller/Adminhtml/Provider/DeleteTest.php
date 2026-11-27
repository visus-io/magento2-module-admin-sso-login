<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Provider;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class DeleteTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::provider_delete';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/provider/delete';

    /**
     * @var string
     */
    protected $httpMethod = Http::METHOD_POST;

    #[DataFixture(Provider::class, as: 'provider')]
    public function testDeleteRemovesProvider(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->delete((int)$provider->getProviderId());

        $this->assertRedirect($this->stringContains('visus_sso/provider/index'));
        $this->assertSessionMessages(
            $this->equalTo(['You deleted the identity provider.']),
            MessageInterface::TYPE_SUCCESS
        );
        $this->expectException(NoSuchEntityException::class);

        $this->_objectManager->create(ProviderRepositoryInterface::class)->getById((int)$provider->getProviderId());
    }

    #[
        DataFixture(Provider::class, ['code' => 'okta'], 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$']),
    ]
    public function testDeleteRefusesProviderThatHasDomains(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->delete((int)$provider->getProviderId());

        $this->assertRedirect($this->stringContains('provider_id/' . $provider->getProviderId()));
        $this->assertSessionMessages(
            $this->equalTo([
                'The &quot;okta&quot; SSO provider has 1 domain(s). Remove its domains, then delete the provider.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $this->assertSame(
            'okta',
            $this->_objectManager->create(ProviderRepositoryInterface::class)
                ->getById((int)$provider->getProviderId())
                ->getCode()
        );
    }

    #[DataFixture(Provider::class, ['code' => 'okta'], 'provider')]
    public function testDeleteWithoutPasswordKeepsProvider(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->delete((int)$provider->getProviderId(), '');

        $this->assertRedirect($this->stringContains('provider_id/' . $provider->getProviderId()));
        $this->assertSame(
            'okta',
            $this->_objectManager->create(ProviderRepositoryInterface::class)
                ->getById((int)$provider->getProviderId())
                ->getCode()
        );
    }

    #[DataFixture(Provider::class, as: 'provider')]
    public function testGetRequestIsRejected(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');
        $this->getRequest()->setMethod(Http::METHOD_GET)->setParam('provider_id', $provider->getProviderId());

        $this->dispatch($this->uri);

        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
    }

    /**
     * Post a delete request.
     *
     * @param int $providerId
     * @param string $password The current password of the admin user
     */
    private function delete(int $providerId, string $password = Bootstrap::ADMIN_PASSWORD): void
    {
        $this->getRequest()->setMethod(Http::METHOD_POST)->setParams([
            'provider_id' => $providerId,
            'current_password' => $password,
        ]);

        $this->dispatch($this->uri);
    }

    #[DataFixture(Provider::class, ['code' => 'okta'], 'provider')]
    public function testDeleteRefusesTheProviderOfTheSsoLogin(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');
        $this->_objectManager->get(SsoSession::class)->start((int)$provider->getProviderId(), false);

        $this->delete((int)$provider->getProviderId());

        $this->assertRedirect($this->stringContains('provider_id/' . $provider->getProviderId()));
        $this->assertSessionMessages(
            $this->equalTo([
                'You cannot change the &quot;Okta&quot; identity provider because it controls your own SSO login. '
                . 'Ask another admin user to change it.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $this->assertSame(
            'okta',
            $this->_objectManager->create(ProviderRepositoryInterface::class)
                ->getById((int)$provider->getProviderId())
                ->getCode()
        );
    }

    #[
        DataFixture(Provider::class, ['code' => 'okta'], 'own'),
        DataFixture(Provider::class, ['code' => 'entra'], 'other'),
    ]
    public function testMassDeleteSkipsTheProviderOfTheSsoLogin(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $own = $fixtures->get('own');
        $other = $fixtures->get('other');
        $this->_objectManager->get(SsoSession::class)->start((int)$own->getProviderId(), false);

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParams([
            'namespace' => 'visus_admin_sso_provider_listing',
            'selected' => [$own->getProviderId(), $other->getProviderId()],
            'current_password' => Bootstrap::ADMIN_PASSWORD,
        ]);
        $this->dispatch('backend/visus_sso/provider/massDelete');

        $this->assertSessionMessages(
            $this->equalTo([
                'You cannot change the &quot;Okta&quot; identity provider because it controls your own SSO login. '
                . 'Ask another admin user to change it.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $repository = $this->_objectManager->create(ProviderRepositoryInterface::class);
        $this->assertSame('okta', $repository->getById((int)$own->getProviderId())->getCode());
        $this->expectException(NoSuchEntityException::class);

        $repository->getById((int)$other->getProviderId());
    }
}
