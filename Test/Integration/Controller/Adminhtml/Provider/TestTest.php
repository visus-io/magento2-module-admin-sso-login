<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Provider;

use DOMDocument;
use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\User;
use Visus\AdminSsoLogin\Controller\Adminhtml\Provider\TestResult;
use Visus\AdminSsoLogin\Service\Sso\RequestCookie;
use Visus\AdminSsoLogin\Service\Sso\TestResultStore;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class TestTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::provider_test';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/provider/test';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function tearDown(): void
    {
        unset($_COOKIE[RequestCookie::NAME]);
        parent::tearDown();
    }

    #[DataFixture(Provider::class, ['code' => 'okta', 'is_active' => false], 'provider')]
    public function testTestRedirectsInactiveProviderToIdentityProviderWithTestRequest(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->dispatch($this->uri . '/provider_id/' . $provider->getProviderId());

        $location = (string)$this->getResponse()->getHeader('Location')?->getFieldValue();
        $this->assertStringStartsWith('https://okta.example.com/sso?SAMLRequest=', $location);

        parse_str((string)parse_url($location, PHP_URL_QUERY), $query);
        $document = new DOMDocument();
        $this->assertTrue($document->loadXML((string)gzinflate(base64_decode($query['SAMLRequest']))));

        $requestId = $document->documentElement->getAttribute('ID');
        $connection = $this->_objectManager->get(ResourceConnection::class)->getConnection();
        $this->assertSame(
            (string)$this->getTesterId(),
            $connection->fetchOne(
                $connection->select()
                    ->from($connection->getTableName('visus_admin_sso_request'), 'test_admin_user_id')
                    ->where('request_id = ?', $requestId)
            )
        );
    }

    public function testTestOfUnknownProviderGoesToResultWithReason(): void
    {
        $this->dispatch($this->uri . '/provider_id/999999');

        $this->assertRedirect($this->stringContains(TestResult::ROUTE . '/' . TestResult::TOKEN_PARAM . '/'));

        $location = (string)$this->getResponse()->getHeader('Location')?->getFieldValue();
        $this->assertSame(1, preg_match('#/token/([0-9a-f]{32})/#', $location, $matches));

        $result = $this->_objectManager->get(TestResultStore::class)->take($matches[1], $this->getTesterId());
        $this->assertSame('The identity provider does not exist.', $result['failure_reason'] ?? null);
    }

    /**
     * Get the ID of the admin user of the integration tests.
     */
    private function getTesterId(): int
    {
        return (int)$this->_objectManager->create(User::class)->loadByUsername(Bootstrap::ADMIN_NAME)->getId();
    }
}
