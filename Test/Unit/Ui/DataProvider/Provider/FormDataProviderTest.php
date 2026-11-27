<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Ui\DataProvider\Provider;

use Magento\Backend\Model\Auth;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\RequestInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Api\DomainRepositoryInterface;
use Visus\AdminSsoLogin\Model\Provider;
use Visus\AdminSsoLogin\Model\ResourceModel\Identity as IdentityResource;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\Collection;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\CollectionFactory;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\Provider\Settings;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;
use Visus\AdminSsoLogin\Service\Sso\IdentityVerification;
use Visus\AdminSsoLogin\Service\Sso\ManagedUser;
use Visus\AdminSsoLogin\Service\Sso\OwnSsoRecords;
use Visus\AdminSsoLogin\Ui\DataProvider\IdentityVerificationMeta;
use Visus\AdminSsoLogin\Ui\DataProvider\LockedFormMeta;
use Visus\AdminSsoLogin\Ui\DataProvider\Provider\FormDataProvider;

class FormDataProviderTest extends TestCase
{
    /**
     * @var Collection&Stub
     */
    private Stub $collection;

    /**
     * @var DataPersistorInterface&Stub|DataPersistorInterface&MockObject
     */
    private DataPersistorInterface $dataPersistor;

    /**
     * @var RequestInterface&Stub|RequestInterface&MockObject
     */
    private RequestInterface $request;

    /**
     * @var Endpoints
     */
    private Endpoints $endpoints;

    #[\Override]
    protected function setUp(): void
    {
        $this->collection = $this->createStub(Collection::class);
        $this->dataPersistor = $this->createStub(DataPersistorInterface::class);
        $this->request = $this->createStub(RequestInterface::class);

        $backendUrl = $this->createStub(UrlInterface::class);
        $backendUrl->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string
                => 'https://admin.test/' . $route . '/code/' . $params['code']
        );
        $this->endpoints = new Endpoints($backendUrl);
    }

    public function testNewProviderGetsDefaultSettingsAsFormValues(): void
    {
        $this->collection->method('getItems')->willReturn([]);

        $data = $this->createDataProvider()->getData();

        $this->assertSame('1', $data['']['settings']['want_assertions_signed']);
        $this->assertSame('0', $data['']['settings']['sign_authn_request']);
        $this->assertSame('0', $data['']['is_active']);
    }

    public function testProviderGetsNormalizedSettingsAndCertificateSummary(): void
    {
        $provider = $this->createStub(Provider::class);
        $provider->method('getProviderId')->willReturn(5);
        $provider->method('getCode')->willReturn('okta');
        $provider->method('getData')->willReturn(['provider_id' => '5']);
        $provider->method('getSettings')->willReturn(['sign_authn_request' => true]);
        $provider->method('getIdpX509Cert')->willReturn('not a certificate');
        $this->collection->method('getItems')->willReturn([$provider]);

        $data = $this->createDataProvider()->getData();

        $this->assertSame('1', $data[5]['settings']['sign_authn_request']);
        $this->assertSame('Unreadable certificate', $data[5]['idp_x509_cert_summary']);
        $this->assertSame('https://admin.test/visus_sso/saml/metadata/code/okta', $data[5]['sp_entity_id']);
        $this->assertSame('https://admin.test/visus_sso/saml/acs/code/okta', $data[5]['sp_acs_url']);
    }

    public function testDraftHasNoCertificateSummary(): void
    {
        $provider = $this->createStub(Provider::class);
        $provider->method('getProviderId')->willReturn(5);
        $provider->method('getData')->willReturn(['provider_id' => '5']);
        $provider->method('getSettings')->willReturn([]);
        $provider->method('getIdpX509Cert')->willReturn(null);
        $this->collection->method('getItems')->willReturn([$provider]);

        $this->assertSame('', $this->createDataProvider()->getData()[5]['idp_x509_cert_summary']);
    }

    public function testPersistedInputReplacesStoredValuesOnce(): void
    {
        $this->dataPersistor = $this->createMock(DataPersistorInterface::class);
        $provider = $this->createStub(Provider::class);
        $provider->method('getProviderId')->willReturn(5);
        $provider->method('getData')->willReturn(['provider_id' => '5', 'name' => 'Stored']);
        $provider->method('getSettings')->willReturn([]);
        $this->collection->method('getItems')->willReturn([$provider]);
        $this->dataPersistor->method('get')->willReturn(['provider_id' => '5', 'name' => 'Entered']);
        $this->dataPersistor->expects($this->once())->method('clear')->with('visus_admin_sso_provider');

        $dataProvider = $this->createDataProvider();

        $this->assertSame('Entered', $dataProvider->getData()[5]['name']);
        $this->assertSame('Entered', $dataProvider->getData()[5]['name']);
    }

    public function testProviderGetsMappingRowsAndRoleRulesAsFormValues(): void
    {
        $provider = $this->createStub(Provider::class);
        $provider->method('getProviderId')->willReturn(5);
        $provider->method('getData')->willReturn(['provider_id' => '5']);
        $provider->method('getSettings')->willReturn([
            'attribute_mapping' => ['email' => 'mail', 'interface_locale' => 'locale'],
            'custom_attributes' => [['code' => 'department', 'attribute' => 'dept']],
            'role_mapping' => [
                'attribute' => 'groups',
                'rules' => [['value' => 'admins', 'role_id' => 1]],
                'deny_unmatched' => true,
            ],
        ]);
        $this->collection->method('getItems')->willReturn([$provider]);

        $settings = $this->createDataProvider()->getData()[5]['settings'];

        $this->assertSame('mail', $settings['attribute_mapping']['email']);
        $this->assertArrayNotHasKey('interface_locale', $settings['attribute_mapping']);
        $this->assertSame(
            [['field' => 'interface_locale', 'attribute' => 'locale']],
            $settings['additional_user_fields']
        );
        $this->assertSame([['code' => 'department', 'attribute' => 'dept']], $settings['custom_attributes']);
        $this->assertSame([['value' => 'admins', 'role_id' => '1']], $settings['role_mapping']['rules']);
        $this->assertSame('1', $settings['role_mapping']['deny_unmatched']);
        $this->assertSame('0', $settings['role_mapping']['sync_on_login']);
    }

    public function testPersistedInputKeepsInvalidRows(): void
    {
        $this->collection->method('getItems')->willReturn([]);
        $this->dataPersistor->method('get')->willReturn(['settings' => [
            'custom_attributes' => ['3' => ['code' => 'Bad Code', 'attribute' => 'x']],
            'role_mapping' => ['rules' => [['value' => 'admins', 'role_id' => '']]],
        ]]);

        $settings = $this->createDataProvider()->getData()['']['settings'];

        $this->assertSame([['code' => 'Bad Code', 'attribute' => 'x']], $settings['custom_attributes']);
        $this->assertSame([['value' => 'admins', 'role_id' => '']], $settings['role_mapping']['rules']);
    }

    public function testCodeIsDisabledForSavedProvider(): void
    {
        $this->request = $this->createMock(RequestInterface::class);
        $this->request->method('getParam')->with('provider_id')->willReturn('5');

        $meta = $this->createDataProvider()->getMeta();

        $this->assertTrue($meta['general']['children']['code']['arguments']['data']['config']['disabled']);
        $this->assertArrayNotHasKey('service_provider', $meta);
    }

    public function testCodeIsEditableForNewProvider(): void
    {
        $this->request->method('getParam')->willReturn(null);

        $meta = $this->createDataProvider()->getMeta();

        $this->assertArrayNotHasKey('general', $meta);
        $this->assertFalse($meta['service_provider']['arguments']['data']['config']['visible']);
    }

    /**
     * @return FormDataProvider
     */
    private function createDataProvider(): FormDataProvider
    {
        $collectionFactory = $this->createStub(CollectionFactory::class);
        $collectionFactory->method('create')->willReturn($this->collection);

        return new FormDataProvider(
            'visus_admin_sso_provider_form_data_source',
            'provider_id',
            'provider_id',
            $collectionFactory,
            $this->dataPersistor,
            $this->request,
            new Settings(['interface_locale' => 'Interface Locale']),
            new CertificateFormatter(),
            $this->endpoints,
            new IdentityVerificationMeta(new IdentityVerification(
                $this->createStub(Auth::class),
                new ManagedUser(
                    $this->createStub(IdentityResource::class),
                    $this->createStub(DomainRepositoryInterface::class)
                ),
                $this->createStub(UrlInterface::class)
            )),
            $this->createStub(OwnSsoRecords::class),
            new LockedFormMeta()
        );
    }
}
