<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Provider;

use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

/**
 * Integration tests of the Provider Edit and NewAction controllers.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class EditTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::provider_save';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/provider/new';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    public function testNewPageRendersFormWithDefaultSettings(): void
    {
        $this->dispatch($this->uri);

        $body = $this->getResponse()->getBody();
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString('<title>New Identity Provider', $body);
        $this->assertStringContainsString('visus_admin_sso_provider_form', $body);
        $this->assertStringContainsString('"want_assertions_signed":"1"', $body);
        $this->assertStringNotContainsString('visus_sso\\u002Fprovider\\u002Fdelete', $body);
        $this->assertStringContainsString('Import Metadata', $body);
        $this->assertStringContainsString('import_metadata_modal', $body);
        $this->assertStringContainsString('Visus_AdminSsoLogin\\/js\\/form\\/element\\/metadata-uploader', $body);
        $this->assertStringContainsString('visus_sso\\/provider\\/importMetadata', $body);
        $this->assertStringContainsString('Visus_AdminSsoLogin\\/js\\/form\\/element\\/attribute-input', $body);
        $this->assertStringContainsString('"role_mapping":{', $body);
        $this->assertStringContainsString('Interface Locale', $body);
        $this->assertStringContainsString('Visus_AdminSsoLogin\\/js\\/form\\/element\\/attribute-preset', $body);
        $this->assertStringContainsString('Microsoft Entra ID', $body);
    }

    #[DataFixture(
        Provider::class,
        [
            'code' => 'entra',
            'settings' => [
                'attribute_mapping' => ['firstname' => 'givenName'],
                'custom_attributes' => [['code' => 'department', 'attribute' => 'dept']],
            ],
        ],
        'provider'
    )]
    public function testEditPageRendersProviderAndDeleteButton(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->dispatch('backend/visus_sso/provider/edit/provider_id/' . $provider->getProviderId());

        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString('<title>Edit Identity Provider &quot;Entra&quot;', $body);
        $this->assertStringContainsString('"givenName"', $body);
        $this->assertStringContainsString('"code":"department"', $body);
        $this->assertStringContainsString('SHA-256 ', $body);
        $this->assertStringContainsString('Visus_AdminSsoLogin\\/js\\/identity-check-button', $body);
        $this->assertStringContainsString('visus_sso\\/provider\\/delete', $body);
        $this->assertStringContainsString('Import Metadata', $body);
        $this->assertStringContainsString('Save and Continue Edit', $body);
        $this->assertStringContainsString('id="save"', $body);
    }

    public function testEditOfMissingProviderRedirectsToGrid(): void
    {
        $this->dispatch('backend/visus_sso/provider/edit/provider_id/999999');

        $this->assertRedirect($this->stringContains('visus_sso/provider/index'));
        $this->assertSessionMessages(
            $this->equalTo(['The SSO provider with the &quot;999999&quot; ID does not exist.']),
            MessageInterface::TYPE_ERROR
        );
    }

    #[DataFixture(Provider::class, ['code' => 'okta'], 'provider')]
    public function testEditPageOfTheProviderOfTheSsoLoginIsReadOnly(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');
        $this->_objectManager->get(SsoSession::class)->start((int)$provider->getProviderId(), false);

        $this->dispatch('backend/visus_sso/provider/edit/provider_id/' . $provider->getProviderId());

        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString('<title>View Identity Provider &quot;Okta&quot;', $body);
        $this->assertStringContainsString(
            'This identity provider controls your own SSO login, so you can only view it. '
            . 'Ask another admin user to change it.',
            $body
        );
        $this->assertMatchesRegularExpression('#"label":"General","sortOrder":"10","disabled":true}#', $body);
        $this->assertMatchesRegularExpression('#"label":"Signing And Encryption"[^}]*"disabled":true}#', $body);
        $this->assertStringNotContainsString('visus_sso\\/provider\\/delete', $body);
        $this->assertStringNotContainsString('Import Metadata', $body);
        $this->assertStringNotContainsString('Save and Continue Edit', $body);
        $this->assertStringNotContainsString('id="save"', $body);
    }
}
