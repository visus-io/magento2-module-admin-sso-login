<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Provider;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Controller\Adminhtml\Index\Index as SsoIndex;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

#[AppArea('adminhtml')]
class IndexTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::provider';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/provider/index';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    public function testPageRendersTitleAndGrid(): void
    {
        $this->dispatch($this->uri);

        $body = $this->getResponse()->getBody();
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString('<title>SSO Identity Providers', $body);
        $this->assertStringContainsString('visus_admin_sso_provider_listing', $body);

        $menu = $this->_objectManager->get(LayoutInterface::class)->getBlock('menu');
        $this->assertSame(SsoIndex::MENU_ID, $menu->getActive());
        $this->assertStringContainsString('visus-sso-nav', $body);
        $this->assertMatchesRegularExpression(
            '#admin__page-nav-item item _active[^"]*">\s*<a href="[^"]*/visus_sso/provider/index/#',
            $body
        );
    }

    public function testPostRequestIsRejected(): void
    {
        $this->getRequest()->setMethod('POST');

        $this->dispatch($this->uri);

        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
        $this->assertSame('noroute', $this->getRequest()->getControllerName());
        $this->assertStringNotContainsString('visus_admin_sso_provider_listing', $this->getResponse()->getBody());
    }

    #[
        DbIsolation(true),
        DataFixture(Provider::class, ['code' => 'okta'], 'own'),
        DataFixture(Provider::class, ['code' => 'entra', 'name' => 'R&D <Entra>'], 'other'),
    ]
    public function testGridOffersOnlyAViewOfTheProviderOfTheSsoLogin(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $ownId = (int)$fixtures->get('own')->getProviderId();
        $otherId = (int)$fixtures->get('other')->getProviderId();
        $this->_objectManager->get(SsoSession::class)->start($ownId, false);

        $rows = $this->renderRows('visus_admin_sso_provider_listing', 'provider_id');

        $this->assertSame('View', (string)$rows[$ownId]['actions']['edit']['label']);
        $this->assertArrayNotHasKey('delete', $rows[$ownId]['actions']);
        $this->assertSame('Edit', (string)$rows[$otherId]['actions']['edit']['label']);
        $this->assertArrayHasKey('delete', $rows[$otherId]['actions']);
        $this->assertTrue($rows[$otherId]['actions']['delete']['identityCheck']);
        $this->assertSame(
            'Delete "R&amp;D &lt;Entra&gt;"',
            (string)$rows[$otherId]['actions']['delete']['confirm']['title']
        );
        $this->assertSame(
            'Are you sure you want to delete "R&D <Entra>"?',
            (string)$rows[$otherId]['actions']['delete']['confirm']['message']
        );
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
