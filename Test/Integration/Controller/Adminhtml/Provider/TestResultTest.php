<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Provider;

use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Service\Sso\TestResult;
use Visus\AdminSsoLogin\Service\Sso\TestResultStore;

#[AppArea('adminhtml')]
class TestResultTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::provider_test';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/provider/testResult';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    public function testResultPageHandsResultOfTesterToScriptOnce(): void
    {
        $store = $this->_objectManager->get(TestResultStore::class);
        $token = $store->save(new TestResult($this->getTesterId(), 3, 'Okta <Test>', 'Something <b>failed</b>.'));

        $this->dispatch($this->uri . '/token/' . $token);

        $body = $this->getResponse()->getBody();
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString('Visus_AdminSsoLogin\/js\/provider\/test-result', $body);
        $this->assertStringContainsString('"provider_name":"Okta \\u003CTest\\u003E"', $body);
        $this->assertStringNotContainsString('Okta <Test>', $body);
        $this->assertStringNotContainsString('<b>failed</b>', $body);
        $this->assertNull($store->take($token, $this->getTesterId()));
    }

    public function testResultPageDoesNotShowResultOfOtherTester(): void
    {
        $store = $this->_objectManager->get(TestResultStore::class);
        $token = $store->save(new TestResult($this->getTesterId() + 1, 3, 'Okta', null));

        $this->dispatch($this->uri . '/token/' . $token);

        $this->assertStringContainsString('belongs to another admin user', $this->getResponse()->getBody());
        $this->assertNotNull($store->take($token, $this->getTesterId() + 1));
    }

    /**
     * Get the ID of the admin user of the integration tests.
     */
    private function getTesterId(): int
    {
        return (int)$this->_objectManager->create(User::class)->loadByUsername(Bootstrap::ADMIN_NAME)->getId();
    }
}
