<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\SpKey;

use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class DownloadCertificateTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::sp_key';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/spkey/downloadcertificate';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    #[DataFixture(ServiceProviderKey::class, as: 'key')]
    public function testDownloadReturnsCertificateOfKey(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');

        $this->dispatch($this->uri . '/key_id/' . $key->getKeyId());

        $response = $this->getResponse();
        $this->assertSame(200, $response->getHttpResponseCode());
        $this->assertSame('application/x-x509-ca-cert', $response->getHeader('Content-Type')->getFieldValue());
        $this->assertSame(
            sprintf('attachment; filename="sp-key-%d.cer"', $key->getKeyId()),
            $response->getHeader('Content-Disposition')->getFieldValue()
        );
        $this->assertSame('nosniff', $response->getHeader('X-Content-Type-Options')->getFieldValue());

        $body = $response->getBody();
        $this->assertNotFalse(openssl_x509_read($body));
        $this->assertSame(
            openssl_x509_fingerprint((string)$key->getX509Cert(), 'sha256'),
            openssl_x509_fingerprint($body, 'sha256')
        );
        $this->assertStringNotContainsString('PRIVATE KEY', $body);
    }

    #[DataFixture(ServiceProviderKey::class, as: 'key')]
    public function testGridRowLinksToDownload(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');
        $this->getRequest()->setParams(['namespace' => 'visus_admin_sso_sp_key_listing', 'isAjax' => 'true']);

        $this->dispatch('backend/mui/index/render');

        $this->assertStringContainsString(
            'visus_sso\\/spkey\\/downloadCertificate\\/key_id\\/' . $key->getKeyId() . '\\/',
            $this->getResponse()->getBody()
        );
    }

    public function testDownloadRedirectsToGridForUnknownKey(): void
    {
        $this->dispatch($this->uri . '/key_id/999999');

        $this->assertRedirect($this->stringContains('visus_sso/spkey/index'));
        $this->assertSessionMessages($this->logicalNot($this->isEmpty()), MessageInterface::TYPE_ERROR);
    }
}
