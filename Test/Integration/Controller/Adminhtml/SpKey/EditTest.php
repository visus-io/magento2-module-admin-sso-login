<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\SpKey;

use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;

/**
 * Integration tests of the SpKey Edit and NewAction controllers.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class EditTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::sp_key_save';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/spkey/new';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    #[DataFixture(ServiceProviderKey::class, as: 'key')]
    public function testEditPageAsksForThePasswordOfTheAdmin(): void
    {
        $key = DataFixtureStorageManager::getStorage()->get('key');

        $this->dispatch('backend/visus_sso/spkey/edit/key_id/' . $key->getKeyId());

        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString('"current_password":{', $body);
        $this->assertStringContainsString('Visus_AdminSsoLogin\\/js\\/form\\/element\\/reauth-button', $body);
        $this->assertStringContainsString(
            '"Visus_AdminSsoLogin\\/js\\/identity-check":{"managed":false,"reauthUrl":""}',
            $body
        );
        $this->assertStringContainsString('Visus_AdminSsoLogin\\/js\\/identity-check-button', $body);
    }
}
