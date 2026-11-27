<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\SpKey;

use Magento\Framework\App\Request\Http;
use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class GenerateTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::sp_key_save';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/spkey/generate';

    /**
     * @var string
     */
    protected $httpMethod = Http::METHOD_POST;

    public function testGenerateSavesActiveKeyPair(): void
    {
        $repository = $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class);
        $before = count($repository->getActiveList());

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParam('current_password', Bootstrap::ADMIN_PASSWORD);
        $this->dispatch($this->uri);

        $keys = $repository->getActiveList();
        $this->assertCount($before + 1, $keys);

        $key = $keys[0];
        $this->assertRedirect($this->stringContains('key_id/' . $key->getKeyId()));
        $this->assertTrue(openssl_x509_check_private_key($key->getX509Cert(), $key->getPrivateKey()));
    }

    public function testGenerateWithWrongPasswordCreatesNoKey(): void
    {
        $repository = $this->_objectManager->create(ServiceProviderKeyRepositoryInterface::class);
        $before = count($repository->getActiveList());

        $this->getRequest()->setMethod(Http::METHOD_POST)->setParam('current_password', 'wrong');
        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('visus_sso/spkey/index'));
        $this->assertCount($before, $repository->getActiveList());
    }

    public function testGetRequestIsRejected(): void
    {
        $this->getRequest()->setMethod(Http::METHOD_GET);

        $this->dispatch($this->uri);

        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
    }
}
