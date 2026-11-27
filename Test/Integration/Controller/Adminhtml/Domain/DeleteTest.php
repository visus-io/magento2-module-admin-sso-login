<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Domain;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Test\Fixture\User as UserFixture;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\ManagedAdminLogin;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class DeleteTest extends AbstractBackendController
{
    use ManagedAdminLogin;

    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::domain_delete';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/domain/delete';

    /**
     * @var string
     */
    protected $httpMethod = Http::METHOD_POST;

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'domain'),
    ]
    public function testDeleteRemovesDomain(): void
    {
        $domain = DataFixtureStorageManager::getStorage()->get('domain');

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParams([
            'domain_id' => $domain->getDomainId(),
            'current_password' => Bootstrap::ADMIN_PASSWORD,
        ]);
        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('visus_sso/domain/index'));
        $this->expectException(NoSuchEntityException::class);

        $this->_objectManager->create(DomainRepositoryInterface::class)->getById((int)$domain->getDomainId());
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net'], 'domain'),
    ]
    public function testDeleteWithoutPasswordKeepsDomain(): void
    {
        $domain = DataFixtureStorageManager::getStorage()->get('domain');

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParam('domain_id', $domain->getDomainId());
        $this->dispatch($this->uri);

        $this->assertSame(
            'example.net',
            $this->_objectManager->create(DomainRepositoryInterface::class)
                ->getById((int)$domain->getDomainId())
                ->getDomain()
        );
    }

    #[
        DataFixture(UserFixture::class, ['username' => 'own', 'email' => self::SSO_EMAIL, 'role_id' => 1], 'admin'),
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => self::SSO_DOMAIN], 'domain'),
    ]
    public function testDeleteRefusesTheDomainOfTheAdmin(): void
    {
        $domain = DataFixtureStorageManager::getStorage()->get('domain');
        $this->loginAsManagedAdmin();

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParam('domain_id', $domain->getDomainId());
        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('domain_id/' . $domain->getDomainId()));
        $this->assertSessionMessages(
            $this->equalTo([
                'You cannot change the &quot;sso.example.org&quot; domain because it controls your own SSO login. '
                . 'Ask another admin user to change it.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $this->assertSame(
            self::SSO_DOMAIN,
            $this->_objectManager->create(DomainRepositoryInterface::class)
                ->getById((int)$domain->getDomainId())
                ->getDomain()
        );
    }

    #[
        DataFixture(UserFixture::class, ['username' => 'own', 'email' => self::SSO_EMAIL, 'role_id' => 1], 'admin'),
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => self::SSO_DOMAIN], 'own'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net'], 'other'),
    ]
    public function testMassDeleteSkipsTheDomainOfTheAdmin(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $own = $fixtures->get('own');
        $other = $fixtures->get('other');
        $this->loginAsManagedAdmin();

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParams([
            'namespace' => 'visus_admin_sso_domain_listing',
            'selected' => [$own->getDomainId(), $other->getDomainId()],
        ]);
        $this->dispatch('backend/visus_sso/domain/massDelete');

        $this->assertSessionMessages(
            $this->equalTo([
                'You cannot change the &quot;sso.example.org&quot; domain because it controls your own SSO login. '
                . 'Ask another admin user to change it.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $repository = $this->_objectManager->create(DomainRepositoryInterface::class);
        $this->assertSame(self::SSO_DOMAIN, $repository->getById((int)$own->getDomainId())->getDomain());
        $this->expectException(NoSuchEntityException::class);

        $repository->getById((int)$other->getDomainId());
    }
}
