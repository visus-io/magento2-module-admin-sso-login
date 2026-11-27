<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Service\ServiceProvider;

use Magento\Backend\Model\UrlInterface;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;

class EndpointsTest extends TestCase
{
    public function testUrlsContainProviderCodeWithoutSecretKey(): void
    {
        $backendUrl = $this->createStub(UrlInterface::class);
        $backendUrl->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => $route . '?' . http_build_query($params)
        );
        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('getCode')->willReturn('okta');
        $endpoints = new Endpoints($backendUrl);

        $this->assertSame('visus_sso/saml/metadata?code=okta&_nosecret=1', $endpoints->getEntityId($provider));
        $this->assertSame('visus_sso/saml/acs?code=okta&_nosecret=1', $endpoints->getAcsUrl($provider));
        $this->assertSame('visus_sso/saml/login?code=okta&_nosecret=1', $endpoints->getLoginUrl($provider));
    }

    public function testAcsPathCoversAcsUrlOfEachProvider(): void
    {
        $backendUrl = $this->createMock(UrlInterface::class);
        $backendUrl->method('getUrl')->with('visus_sso/saml/acs', ['_nosecret' => true])
            ->willReturn('https://admin.test/backend/visus_sso/saml/acs/');

        $this->assertSame('/backend/visus_sso/saml/acs/', new Endpoints($backendUrl)->getAcsPath());
    }
}
