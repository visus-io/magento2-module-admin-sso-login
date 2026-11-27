<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\SpKey;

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
    protected $resource = 'Visus_AdminSsoLogin::sp_key';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/spkey/index';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    public function testPageRendersTitleAndGrid(): void
    {
        $this->dispatch($this->uri);

        $body = $this->getResponse()->getBody();
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString('<title>SSO Service Provider Keys', $body);
        $this->assertStringContainsString('visus_admin_sso_sp_key_listing', $body);

        $menu = $this->_objectManager->get(LayoutInterface::class)->getBlock('menu');
        $this->assertSame(SsoIndex::MENU_ID, $menu->getActive());
        $this->assertStringContainsString('visus-sso-nav', $body);
        $this->assertMatchesRegularExpression(
            '#admin__page-nav-item item _active[^"]*">\s*<a href="[^"]*/visus_sso/spkey/index/#',
            $body
        );
    }

    public function testPageAsksForThePasswordOfTheAdmin(): void
    {
        $this->dispatch($this->uri);

        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString(
            '"Visus_AdminSsoLogin\\/js\\/identity-check":{"managed":false,"reauthUrl":""}',
            $body
        );
        $this->assertStringContainsString('Visus_AdminSsoLogin\\/js\\/grid\\/identity-massactions', $body);
        $this->assertStringContainsString('Visus_AdminSsoLogin\\/js\\/grid\\/columns\\/identity-actions', $body);
        $this->assertStringContainsString('Visus_AdminSsoLogin\\/js\\/identity-check-button', $body);
    }

    public function testPostRequestIsRejected(): void
    {
        $this->getRequest()->setMethod('POST');

        $this->dispatch($this->uri);

        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
        $this->assertSame('noroute', $this->getRequest()->getControllerName());
        $this->assertStringNotContainsString('visus_admin_sso_sp_key_listing', $this->getResponse()->getBody());
    }
}
