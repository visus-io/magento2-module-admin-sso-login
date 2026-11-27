<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Saml;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Result\PageFactory;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractController;
use PHPUnit\Framework\Attributes\DataProvider;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Block\Adminhtml\Login\SsoSwitch;
use Visus\AdminSsoLogin\Controller\Adminhtml\Saml\Acs;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\Provider;

/**
 * Integration tests of the SSO domain lookup of the login form, and of the login form itself.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
#[
    DataFixture(Provider::class, ['code' => 'okta'], 'provider'),
    DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.com']),
]
class LookupTest extends AbstractController
{
    private const string LOOKUP_URI = 'backend/visus_sso/saml/lookup';

    /**
     * @var ProviderInterface
     */
    private ProviderInterface $provider;

    /**
     * @inheritDoc
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->provider = DataFixtureStorageManager::getStorage()->get('provider');
    }

    /**
     * @param string $domain
     */
    #[DataProvider('ssoDomainProvider')]
    public function testLookupAnswersLoginUrlOfSsoDomain(string $domain): void
    {
        $this->assertSame(
            ['sso' => true, 'url' => $this->_objectManager->get(Endpoints::class)->getLoginUrl($this->provider)],
            $this->lookup($domain)
        );
        $this->assertFalse($this->_objectManager->get(AuthSession::class)->isLoggedIn());
    }

    /**
     * @return array<string,array{string}>
     */
    public static function ssoDomainProvider(): array
    {
        return [
            'exact' => ['example.com'],
            'uppercase' => ['EXAMPLE.com'],
            'trailing dot' => ['example.com.'],
        ];
    }

    public function testLookupStartsLoginAtProvider(): void
    {
        $url = (string)$this->lookup('example.com')['url'];

        $this->assertStringContainsString(Endpoints::LOGIN_ROUTE . '/' . Endpoints::CODE_PARAM . '/okta', $url);
    }

    /**
     * @param string $domain
     */
    #[DataProvider('otherDomainProvider')]
    public function testLookupRefusesOtherValues(string $domain): void
    {
        $this->assertSame(['sso' => false], $this->lookup($domain));
    }

    /**
     * @return array<string,array{string}>
     */
    public static function otherDomainProvider(): array
    {
        return [
            'unknown domain' => ['other.com'],
            'parent domain' => ['com'],
            'subdomain' => ['mail.example.com'],
            'empty' => [''],
            'email address' => ['ada@example.com'],
            'sql' => ["example.com' OR '1'='1"],
            'too long' => [str_repeat('a', 250) . '.example.com'],
        ];
    }

    #[
        DataFixture(Provider::class, ['is_active' => false], 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => 'example.com']),
    ]
    public function testLookupAnswersSsoForInactiveProvider(): void
    {
        $this->assertTrue($this->lookup('example.com')['sso']);
    }

    #[
        DataFixture(Provider::class, as: 'provider'),
        DataFixture(
            Domain::class,
            ['provider_id' => '$provider.provider_id$', 'domain' => 'example.com', 'is_verified' => false]
        ),
    ]
    public function testLookupRefusesUnverifiedDomain(): void
    {
        $this->assertSame(['sso' => false], $this->lookup('example.com'));
    }

    public function testLoginFormLoadsSsoSwitch(): void
    {
        $this->_objectManager->get(DesignInterface::class)
            ->setArea(FrontNameResolver::AREA_CODE)
            ->setDefaultDesignTheme();
        $page = $this->_objectManager->get(PageFactory::class)->create();
        $page->addHandle('adminhtml_auth_login');
        $layout = $page->getLayout();
        $block = $layout->getBlock('visus_admin_sso_login_switch');

        $this->assertInstanceOf(SsoSwitch::class, $block);
        $this->assertSame('form.additional.info', $layout->getParentName('visus_admin_sso_login_switch'));

        $html = $block->toHtml();
        $this->assertStringContainsString('"#login-form":{"Visus_AdminSsoLogin\\/js\\/login\\/sso-switch"', $html);
        $this->assertStringContainsString('visus_sso\\/saml\\/lookup', $html);
        $this->assertStringNotContainsString('Single sign-on failed', $html);
    }

    public function testLoginFormShowsErrorOfFailedSsoLogin(): void
    {
        $this->_objectManager->get(DesignInterface::class)
            ->setArea(FrontNameResolver::AREA_CODE)
            ->setDefaultDesignTheme();
        $this->getRequest()->setParam(Acs::ERROR_PARAM, '1');
        $page = $this->_objectManager->get(PageFactory::class)->create();
        $page->addHandle('adminhtml_auth_login');

        $this->assertStringContainsString(
            'Single sign-on failed. Contact your administrator.',
            $page->getLayout()->getBlock('visus_admin_sso_login_switch')->toHtml()
        );
    }

    /**
     * Dispatch a lookup.
     *
     * @param string $domain
     * @return array<string,mixed>
     */
    private function lookup(string $domain): array
    {
        $this->getRequest()->setMethod('GET')->setParam('domain', $domain);
        $this->dispatch(self::LOOKUP_URI);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());

        return json_decode((string)$this->getResponse()->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
