<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Domain;

use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Test\Fixture\User as UserFixture;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\ManagedAdminLogin;

/**
 * Integration tests of the Domain Edit and NewAction controllers.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class EditTest extends AbstractBackendController
{
    use ManagedAdminLogin;

    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::domain_save';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/domain/new';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    #[
        DataFixture(Provider::class, ['code' => 'okta'], 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.net'], 'domain'),
    ]
    public function testEditPageRendersDomainAndProviderOptions(): void
    {
        $domain = DataFixtureStorageManager::getStorage()->get('domain');

        $this->dispatch('backend/visus_sso/domain/edit/domain_id/' . $domain->getDomainId());

        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString('<title>Edit Domain &quot;example.net&quot;', $body);
        $this->assertStringContainsString('visus_admin_sso_domain_form', $body);
        $this->assertStringContainsString('"label":"Okta"', $body);
        $this->assertStringContainsString('Save and Continue Edit', $body);
        $this->assertStringContainsString('id="save"', $body);
        $this->assertStringContainsString('visus_sso\\/domain\\/delete', $body);
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$'], 'domain'),
    ]
    public function testEditPageAsksForThePasswordOfTheAdmin(): void
    {
        $domain = DataFixtureStorageManager::getStorage()->get('domain');

        $this->dispatch('backend/visus_sso/domain/edit/domain_id/' . $domain->getDomainId());

        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString('"current_password":{', $body);
        $this->assertStringContainsString('Visus_AdminSsoLogin\\/js\\/form\\/element\\/reauth-button', $body);
        $this->assertStringContainsString(
            '"Visus_AdminSsoLogin\\/js\\/identity-check":{"managed":false,"reauthUrl":""}',
            $body
        );
        $this->assertStringContainsString('Visus_AdminSsoLogin\\/js\\/identity-check-button', $body);
    }

    #[
        DataFixture(UserFixture::class, ['username' => 'own', 'email' => self::SSO_EMAIL, 'role_id' => 1], 'admin'),
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => self::SSO_DOMAIN], 'domain'),
    ]
    public function testEditPageOfTheDomainOfTheAdminIsReadOnly(): void
    {
        $domain = DataFixtureStorageManager::getStorage()->get('domain');
        $this->loginAsManagedAdmin();

        $this->dispatch('backend/visus_sso/domain/edit/domain_id/' . $domain->getDomainId());

        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString('<title>View Domain &quot;sso.example.org&quot;', $body);
        $this->assertStringContainsString(
            'This domain controls your own SSO login, so you can only view it. Ask another admin user to change it.',
            $body
        );
        $this->assertStringContainsString('"label":"General","sortOrder":"10","disabled":true}', $body);
        $this->assertStringContainsString(
            '"label":"Current User Identity Verification","sortOrder":"100","visible":false}',
            $body
        );
        $this->assertStringNotContainsString('visus_sso\\/domain\\/delete', $body);
        $this->assertStringNotContainsString('Save and Continue Edit', $body);
        $this->assertStringNotContainsString('id="save"', $body);
    }
}
