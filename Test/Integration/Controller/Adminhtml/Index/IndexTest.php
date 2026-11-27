<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Index;

use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * Integration tests of the Index controller that the single sign-on menu opens.
 */
#[AppArea('adminhtml')]
class IndexTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::sso';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/index/index';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    public function testRedirectsToTheIdentityProviders(): void
    {
        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('visus_sso/provider/index'));
    }

    public function testRedirectsToTheFirstAllowedSection(): void
    {
        $acl = $this->_objectManager->get(AclBuilder::class)->getAcl();
        $roles = $this->_auth->getUser()->getRoles();
        foreach (['provider', 'domain', 'sp_key', 'api_token_view'] as $resource) {
            $acl->deny($roles, 'Visus_AdminSsoLogin::' . $resource);
        }

        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('visus_sso/loginlog/index'));
    }

    public function testPostRequestIsRejected(): void
    {
        $this->getRequest()->setMethod('POST');

        $this->dispatch($this->uri);

        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
    }
}
