<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Provider;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Test\Fixture\User as UserFixture;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\ManagedAdminLogin;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class MassStatusTest extends AbstractBackendController
{
    use ManagedAdminLogin;

    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::provider_save';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/provider/massStatus';

    /**
     * @var string
     */
    protected $httpMethod = Http::METHOD_POST;

    #[
        DataFixture(Provider::class, as: 'selected'),
        DataFixture(Provider::class, as: 'other'),
    ]
    public function testMassStatusDisablesSelectedProvidersOnly(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $selected = $fixtures->get('selected');
        $other = $fixtures->get('other');

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParams([
            'status' => '0',
            'namespace' => 'visus_admin_sso_provider_listing',
            'selected' => [$selected->getProviderId()],
            'current_password' => Bootstrap::ADMIN_PASSWORD,
        ]);
        $this->dispatch($this->uri);

        $repository = $this->_objectManager->create(ProviderRepositoryInterface::class);
        $this->assertFalse($repository->getById((int)$selected->getProviderId())->isActive());
        $this->assertTrue($repository->getById((int)$other->getProviderId())->isActive());
    }

    #[DataFixture(Provider::class, as: 'selected')]
    public function testMassStatusWithWrongPasswordChangesNothing(): void
    {
        $selected = DataFixtureStorageManager::getStorage()->get('selected');

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParams([
            'status' => '0',
            'namespace' => 'visus_admin_sso_provider_listing',
            'selected' => [$selected->getProviderId()],
            'current_password' => 'wrong',
        ]);
        $this->dispatch($this->uri);

        $this->assertTrue(
            $this->_objectManager->create(ProviderRepositoryInterface::class)
                ->getById((int)$selected->getProviderId())
                ->isActive()
        );
    }

    #[
        DataFixture(UserFixture::class, ['username' => 'own', 'email' => self::SSO_EMAIL, 'role_id' => 1], 'admin'),
        DataFixture(Provider::class, ['code' => 'okta'], 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => self::SSO_DOMAIN]),
        DataFixture(Provider::class, as: 'other'),
    ]
    public function testMassStatusSkipsTheProviderOfTheDomainOfTheAdmin(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $provider = $fixtures->get('provider');
        $other = $fixtures->get('other');
        $this->loginAsManagedAdmin();

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParams([
            'status' => '0',
            'namespace' => 'visus_admin_sso_provider_listing',
            'selected' => [$provider->getProviderId(), $other->getProviderId()],
        ]);
        $this->dispatch($this->uri);

        $this->assertSessionMessages(
            $this->equalTo([
                'You cannot change the &quot;Okta&quot; identity provider because it controls your own SSO login. '
                . 'Ask another admin user to change it.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $repository = $this->_objectManager->create(ProviderRepositoryInterface::class);
        $this->assertTrue($repository->getById((int)$provider->getProviderId())->isActive());
        $this->assertFalse($repository->getById((int)$other->getProviderId())->isActive());
    }
}
