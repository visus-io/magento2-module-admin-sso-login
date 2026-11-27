<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\ProviderLog;

use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Controller\Adminhtml\Index\Index as SsoIndex;

#[AppArea('adminhtml')]
class IndexTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::provider_log';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/providerlog/index';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    public function testPageRendersTitleAndGrid(): void
    {
        $this->dispatch($this->uri);

        $body = $this->getResponse()->getBody();
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString('<title>SSO Provider Change Log', $body);
        $this->assertStringContainsString('visus_admin_sso_provider_log_listing', $body);

        $menu = $this->_objectManager->get(LayoutInterface::class)->getBlock('menu');
        $this->assertSame(SsoIndex::MENU_ID, $menu->getActive());
        $this->assertStringContainsString('visus-sso-nav', $body);
        $this->assertMatchesRegularExpression(
            '#visus-sso-nav-bar-item _active">\s*<a href="[^"]*/visus_sso/providerlog/index/#',
            $body
        );
    }

    public function testPostRequestIsRejected(): void
    {
        $this->getRequest()->setMethod('POST');

        $this->dispatch($this->uri);

        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
        $this->assertSame('noroute', $this->getRequest()->getControllerName());
        $this->assertStringNotContainsString('visus_admin_sso_provider_log_listing', $this->getResponse()->getBody());
    }
}
