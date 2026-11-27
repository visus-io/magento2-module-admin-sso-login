<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Block\Adminhtml;

use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Block\Adminhtml\Navigation;
use Visus\AdminSsoLogin\Service\Navigation as NavigationModel;

class NavigationTest extends TestCase
{
    /**
     * @var Http&Stub
     */
    private Stub $request;

    /**
     * @var AuthorizationInterface&Stub
     */
    private Stub $authorization;

    /**
     * @var Navigation
     */
    private Navigation $block;

    #[\Override]
    protected function setUp(): void
    {
        $this->request = $this->createStub(Http::class);
        $this->authorization = $this->createStub(AuthorizationInterface::class);

        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params = []): string => 'https://admin/' . $route
                . (isset($params['section']) ? '/section/' . $params['section'] : '')
        );
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($this->request);
        $context->method('getUrlBuilder')->willReturn($urlBuilder);
        $context->method('getAuthorization')->willReturn($this->authorization);

        // The backend Template constructor takes its JSON and directory helpers from the object manager.
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(fn (string $type): object => $this->createStub($type));
        ObjectManager::setInstance($objectManager);

        $this->block = new Navigation($context, new NavigationModel());
    }

    public function testListsEveryGroupAndFlagsTheActiveItem(): void
    {
        $this->authorization->method('isAllowed')->willReturn(true);
        $this->request->method('getControllerName')->willReturn('domainlog');

        $groups = $this->block->getNavGroups();

        $this->assertSame(['Setup', 'Logs', 'Configuration'], array_map(
            static fn (array $group): string => (string)$group['label'],
            $groups
        ));
        $this->assertSame([false, true, false], array_column($groups, 'active'));
        $this->assertSame('https://admin/visus_sso/domainlog/index', $groups[1]['items'][2]['url']);
        $this->assertTrue($groups[1]['items'][2]['active']);
        $this->assertSame(1, count(array_filter(array_column($groups[1]['items'], 'active'))));
        $this->assertSame('https://admin/adminhtml/system_config/edit/section/admin', $groups[2]['items'][0]['url']);
        $this->assertFalse($groups[2]['items'][0]['active']);
    }

    public function testHidesItemsAndGroupsTheAdminUserMayNotSee(): void
    {
        $this->authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => $resource === 'Visus_AdminSsoLogin::login_log'
        );
        $this->request->method('getControllerName')->willReturn('loginlog');

        $groups = $this->block->getNavGroups();

        $this->assertCount(1, $groups);
        $this->assertSame('Logs', (string)$groups[0]['label']);
        $this->assertTrue($groups[0]['active']);
        $this->assertCount(1, $groups[0]['items']);
        $this->assertSame('Login Log', (string)$groups[0]['items'][0]['label']);
    }
}
