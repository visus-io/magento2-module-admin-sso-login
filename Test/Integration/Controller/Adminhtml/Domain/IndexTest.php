<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Domain;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Test\Fixture\User as UserFixture;
use Visus\AdminSsoLogin\Controller\Adminhtml\Index\Index as SsoIndex;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\ManagedAdminLogin;

#[AppArea('adminhtml')]
class IndexTest extends AbstractBackendController
{
    use ManagedAdminLogin;

    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::domain';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/domain/index';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    public function testPageRendersTitleAndGrid(): void
    {
        $this->dispatch($this->uri);

        $body = $this->getResponse()->getBody();
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString('<title>SSO Domains', $body);
        $this->assertStringContainsString('visus_admin_sso_domain_listing', $body);

        $menu = $this->_objectManager->get(LayoutInterface::class)->getBlock('menu');
        $this->assertSame(SsoIndex::MENU_ID, $menu->getActive());
        $this->assertStringContainsString('visus-sso-nav', $body);
        $this->assertMatchesRegularExpression(
            '#admin__page-nav-item item _active[^"]*">\s*<a href="[^"]*/visus_sso/domain/index/#',
            $body
        );
    }

    public function testPostRequestIsRejected(): void
    {
        $this->getRequest()->setMethod('POST');

        $this->dispatch($this->uri);

        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
        $this->assertSame('noroute', $this->getRequest()->getControllerName());
        $this->assertStringNotContainsString('visus_admin_sso_domain_listing', $this->getResponse()->getBody());
    }

    #[
        DbIsolation(true),
        DataFixture(UserFixture::class, ['username' => 'own', 'email' => self::SSO_EMAIL, 'role_id' => 1], 'admin'),
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => self::SSO_DOMAIN], 'own'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net'], 'other'),
    ]
    public function testGridOffersOnlyAViewOfTheDomainOfTheAdmin(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $ownId = (int)$fixtures->get('own')->getDomainId();
        $otherId = (int)$fixtures->get('other')->getDomainId();
        $this->loginAsManagedAdmin();

        $rows = $this->renderRows('visus_admin_sso_domain_listing', 'domain_id');

        $this->assertSame('View', (string)$rows[$ownId]['actions']['edit']['label']);
        $this->assertArrayNotHasKey('delete', $rows[$ownId]['actions']);
        $this->assertSame('Edit', (string)$rows[$otherId]['actions']['edit']['label']);
        $this->assertArrayHasKey('delete', $rows[$otherId]['actions']);
        $this->assertTrue($rows[$otherId]['actions']['delete']['identityCheck']);
    }

    /**
     * Render the rows of a grid, by ID.
     *
     * @param string $namespace
     * @param string $idField
     * @return array<int,array<string,mixed>>
     */
    private function renderRows(string $namespace, string $idField): array
    {
        $this->getRequest()->setParams(['namespace' => $namespace, 'isAjax' => 'true']);
        $this->getRequest()->getHeaders()->addHeaderLine('Accept', 'application/json');
        $this->dispatch('backend/mui/index/render');

        $data = $this->_objectManager->get(Json::class)->unserialize($this->getResponse()->getBody());

        return array_column($data['items'] ?? [], null, $idField);
    }
}
