<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Provider;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\Bootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Test\Fixture\User as UserFixture;
use Visus\AdminSsoLogin\Api\ProviderRepositoryInterface;
use Visus\AdminSsoLogin\Controller\Adminhtml\Provider\Save;
use Visus\AdminSsoLogin\Service\Sso\SsoSession;
use Visus\AdminSsoLogin\Test\Fixture\DeactivateServiceProviderKeys;
use Visus\AdminSsoLogin\Test\Fixture\Domain;
use Visus\AdminSsoLogin\Test\Fixture\KeyPair;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;
use Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\ManagedAdminLogin;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class SaveTest extends AbstractBackendController
{
    use ManagedAdminLogin;

    private const string SHA512 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha512';

    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::provider_save';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/provider/save';

    /**
     * @var string
     */
    protected $httpMethod = Http::METHOD_POST;

    public function testSaveCreatesProviderWithNormalizedSettings(): void
    {
        $this->post([
            'code' => 'okta',
            'name' => 'Okta',
            'is_active' => '1',
            'idp_entity_id' => 'http://www.okta.com/exk1',
            'idp_sso_url' => 'https://example.okta.com/sso',
            'idp_x509_cert' => KeyPair::create()[0],
            'name_id_format' => 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
            'auto_provision' => '0',
            'default_role_id' => '',
            'settings' => [
                'attribute_mapping' => ['email' => 'mail'],
                'want_assertions_signed' => '1',
                'want_response_signed' => '1',
                'force_authn' => '1',
                'signature_algorithm' => self::SHA512,
                'requested_authn_context' => '',
            ],
        ]);

        $this->assertRedirect($this->stringContains('visus_sso/provider/index'));
        $this->assertSessionMessages(
            $this->equalTo(['You saved the identity provider.']),
            MessageInterface::TYPE_SUCCESS
        );
        $provider = $this->_objectManager->create(ProviderRepositoryInterface::class)->getByCode('okta');
        $this->assertTrue($provider->isActive());
        $this->assertNull($provider->getDefaultRoleId());

        $settings = $provider->getSettings();
        $this->assertSame('mail', $settings['attribute_mapping']['email']);
        $this->assertTrue($settings['want_response_signed']);
        $this->assertArrayNotHasKey('force_authn', $settings);
        $this->assertFalse($settings['sign_authn_request']);
        $this->assertSame(self::SHA512, $settings['signature_algorithm']);
        $this->assertSame([], $settings['requested_authn_context']);
    }

    public function testSaveStoresAdditionalFieldsCustomAttributesAndRoleRules(): void
    {
        $this->post([
            'settings' => [
                'attribute_mapping' => ['email' => 'mail'],
                'additional_user_fields' => [['field' => 'interface_locale', 'attribute' => 'locale']],
                'custom_attributes' => [
                    ['record_id' => '0', 'code' => 'department', 'attribute' => 'dept', 'initialize' => 'true'],
                ],
                'role_mapping' => [
                    'attribute' => 'groups',
                    'rules' => [
                        ['record_id' => '0', 'value' => 'editors', 'role_id' => '1', 'position' => '2'],
                        ['record_id' => '1', 'value' => 'admins', 'role_id' => '1', 'position' => '1'],
                    ],
                    'sync_on_login' => '1',
                    'deny_unmatched' => '0',
                ],
            ],
        ] + $this->formOf('okta'));

        $this->assertRedirect($this->stringContains('visus_sso/provider/index'));

        $settings = $this->_objectManager->create(ProviderRepositoryInterface::class)->getByCode('okta')->getSettings();
        $this->assertSame('locale', $settings['attribute_mapping']['interface_locale']);
        $this->assertSame([['code' => 'department', 'attribute' => 'dept']], $settings['custom_attributes']);
        $this->assertSame([
            'attribute' => 'groups',
            'rules' => [['value' => 'admins', 'role_id' => 1], ['value' => 'editors', 'role_id' => 1]],
            'sync_on_login' => true,
            'deny_unmatched' => false,
        ], $settings['role_mapping']);
    }

    #[DataFixture(
        Provider::class,
        ['settings' => ['attribute_mapping' => ['interface_locale' => 'locale']]],
        'provider'
    )]
    public function testRemovingTheLastUserFieldRowClearsTheField(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        // The form posts no rows, and the attribute mapping that it loaded has only the main fields.
        $this->post([
            'provider_id' => $provider->getProviderId(),
            'settings' => ['attribute_mapping' => ['email' => 'mail']],
        ] + $this->formOf('okta'));

        $settings = $this->_objectManager->create(ProviderRepositoryInterface::class)
            ->getById((int)$provider->getProviderId())
            ->getSettings();
        $this->assertNull($settings['attribute_mapping']['interface_locale']);
    }

    public function testDuplicateRoleRuleShowsError(): void
    {
        $this->post([
            'settings' => ['role_mapping' => [
                'attribute' => 'groups',
                'rules' => [['value' => 'admins', 'role_id' => '1'], ['value' => 'admins', 'role_id' => '1']],
            ]],
        ] + $this->formOf('okta'));

        $this->assertRedirect($this->stringContains('visus_sso/provider/new'));
        $this->assertSessionMessages(
            $this->equalTo(['The &quot;admins&quot; group has more than one role rule.']),
            MessageInterface::TYPE_ERROR
        );
    }

    public function testInvalidCustomAttributeShowsError(): void
    {
        $this->post([
            'settings' => ['custom_attributes' => [['code' => 'Department', 'attribute' => 'dept']]],
        ] + $this->formOf('okta'));

        $this->assertRedirect($this->stringContains('visus_sso/provider/new'));
        $this->assertSessionMessages(
            $this->equalTo([
                'The &quot;Department&quot; custom attribute code must start with a lowercase letter, and have up to'
                . ' 64 lowercase letters, digits and &quot;_&quot;.',
            ]),
            MessageInterface::TYPE_ERROR
        );
    }

    public function testInactiveProviderIsSavedWithoutIdpDetails(): void
    {
        $this->post(['code' => 'entra', 'name' => 'Entra', 'is_active' => '0', 'idp_entity_id' => '']);

        $this->assertSessionMessages(
            $this->equalTo(['You saved the identity provider.']),
            MessageInterface::TYPE_SUCCESS
        );
        $provider = $this->_objectManager->create(ProviderRepositoryInterface::class)->getByCode('entra');
        $this->assertFalse($provider->isActive());
        $this->assertNull($provider->getIdpEntityId());
        $this->assertNull($provider->getIdpSsoUrl());
        $this->assertNull($provider->getIdpX509Cert());
    }

    #[DataFixture(
        Provider::class,
        ['is_active' => false, 'idp_entity_id' => null, 'idp_sso_url' => null, 'idp_x509_cert' => null],
        'draft'
    )]
    public function testDraftIsNotActivatedWithoutIdpDetails(): void
    {
        $repository = $this->_objectManager->create(ProviderRepositoryInterface::class);
        $providerId = (int)DataFixtureStorageManager::getStorage()->get('draft')->getProviderId();

        $this->post(['provider_id' => $providerId, 'name' => 'Entra', 'is_active' => '1']);

        $this->assertRedirect($this->stringContains('visus_sso/provider/edit/provider_id/' . $providerId));
        $this->assertSessionMessages(
            $this->containsEqual(
                'To activate the provider, enter the IdP details, or import the IdP metadata. '
                . 'You can save an inactive provider without them.'
            ),
            MessageInterface::TYPE_ERROR
        );
        $this->assertFalse($repository->getById($providerId)->isActive());
    }

    #[DataFixture(Provider::class, as: 'provider')]
    public function testSaveAndContinueReturnsToForm(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->post(['provider_id' => $provider->getProviderId(), 'name' => 'Renamed'] + $this->formOf('okta'), true);

        $this->assertRedirect($this->stringContains('provider_id/' . $provider->getProviderId()));
    }

    #[DataFixture(Provider::class, ['code' => 'okta'], 'provider')]
    public function testSaveKeepsCodeOfExistingProvider(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->post(['provider_id' => $provider->getProviderId(), 'code' => 'changed'] + $this->formOf('okta'));

        $saved = $this->_objectManager->create(ProviderRepositoryInterface::class)
            ->getById((int)$provider->getProviderId());
        $this->assertSame('okta', $saved->getCode());
    }

    public function testInvalidProviderShowsErrorAndKeepsInput(): void
    {
        $this->post(['idp_sso_url' => 'http://insecure.example.com/sso'] + $this->formOf('okta'));

        $this->assertRedirect($this->stringContains('visus_sso/provider/new'));
        $this->assertSessionMessages(
            $this->equalTo(['The IdP single sign-on URL must be an HTTPS URL.']),
            MessageInterface::TYPE_ERROR
        );
        $persisted = $this->_objectManager->get(DataPersistorInterface::class)->get(Save::DATA_PERSISTOR_KEY);
        $this->assertSame('http://insecure.example.com/sso', $persisted['idp_sso_url']);
    }

    public function testEcIdpCertificateIsRejected(): void
    {
        $this->post(['idp_x509_cert' => KeyPair::create(ec: true)[0]] + $this->formOf('okta'));

        $this->assertRedirect($this->stringContains('visus_sso/provider/new'));
        $this->assertSessionMessages(
            $this->equalTo(['IdP signing certificate 1 is not an RSA certificate. The module does not support ECDSA.']),
            MessageInterface::TYPE_ERROR
        );
    }

    #[DataFixture(Provider::class, ['code' => 'okta'])]
    public function testDuplicateCodeIsReported(): void
    {
        $this->post($this->formOf('okta'));

        $this->assertSessionMessages(
            $this->equalTo(['An SSO provider with the &quot;okta&quot; code already exists.']),
            MessageInterface::TYPE_ERROR
        );
    }

    #[DataFixture(Provider::class, as: 'provider')]
    public function testSettingsChangeIsLogged(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');

        $this->post([
            'provider_id' => $provider->getProviderId(),
            'settings' => ['want_assertions_signed' => '0', 'want_response_signed' => '1'],
        ] + $this->formOf('okta'));

        $connection = $this->_objectManager->get(ResourceConnection::class)->getConnection();
        $select = $connection->select()
            ->from($connection->getTableName('visus_admin_sso_provider_log'), ['new_value', 'admin_email'])
            ->where('provider_id = ?', $provider->getProviderId())
            ->where('action = ?', 'update')
            ->where('field = ?', 'settings');
        $row = $connection->fetchRow($select);
        $this->assertIsArray($row);
        $this->assertStringContainsString('"want_assertions_signed":false', $row['new_value']);
        $this->assertNotEmpty($row['admin_email']);
    }

    #[DataFixture(DeactivateServiceProviderKeys::class)]
    public function testSigningWithoutActiveKeyIsRejected(): void
    {
        $this->post(['settings' => ['sign_authn_request' => '1']] + $this->formOf('okta'));

        $this->assertRedirect($this->stringContains('visus_sso/provider/new'));
        $this->assertSessionMessages(
            $this->equalTo([
                'To sign authentication requests, activate or generate a service provider key that has not expired.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $persisted = $this->_objectManager->get(DataPersistorInterface::class)->get(Save::DATA_PERSISTOR_KEY);
        $this->assertSame('1', $persisted['settings']['sign_authn_request']);
        $this->expectException(NoSuchEntityException::class);

        $this->_objectManager->create(ProviderRepositoryInterface::class)->getByCode('okta');
    }

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, ['expires_in' => -86400]),
    ]
    public function testSigningWithOnlyAnExpiredKeyIsRejected(): void
    {
        $this->post(['settings' => ['sign_authn_request' => '1']] + $this->formOf('okta'));

        $this->assertSessionMessages(
            $this->equalTo([
                'To sign authentication requests, activate or generate a service provider key that has not expired.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $this->expectException(NoSuchEntityException::class);

        $this->_objectManager->create(ProviderRepositoryInterface::class)->getByCode('okta');
    }

    #[DataFixture(ServiceProviderKey::class)]
    public function testSigningWithActiveKeyIsSaved(): void
    {
        $this->post(['settings' => ['sign_authn_request' => '1']] + $this->formOf('okta'));

        $this->assertSessionMessages(
            $this->equalTo(['You saved the identity provider.']),
            MessageInterface::TYPE_SUCCESS
        );
        $provider = $this->_objectManager->create(ProviderRepositoryInterface::class)->getByCode('okta');
        $this->assertTrue($provider->getSettings()['sign_authn_request']);
    }

    public function testWrongPasswordSavesNothingAndKeepsNoPassword(): void
    {
        $this->post(['current_password' => 'wrong'] + $this->formOf('okta'));

        $this->assertRedirect($this->stringContains('visus_sso/provider/new'));
        $this->assertSessionMessages(
            $this->equalTo([
                'The password entered for the current user is invalid. Verify the password and try again.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $persisted = $this->_objectManager->get(DataPersistorInterface::class)->get(Save::DATA_PERSISTOR_KEY);
        $this->assertSame('okta', $persisted['code']);
        $this->assertArrayNotHasKey('current_password', $persisted);
        $this->expectException(NoSuchEntityException::class);

        $this->_objectManager->create(ProviderRepositoryInterface::class)->getByCode('okta');
    }

    public function testGetRequestIsRejected(): void
    {
        $this->getRequest()->setMethod(Http::METHOD_GET);

        $this->dispatch($this->uri);

        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
    }

    /**
     * Get the form values of a valid provider.
     *
     * @param string $code
     * @return array<string,mixed>
     */
    private function formOf(string $code): array
    {
        return [
            'code' => $code,
            'name' => ucfirst($code),
            'is_active' => '1',
            'idp_entity_id' => 'https://' . $code . '.example.com/entity',
            'idp_sso_url' => 'https://' . $code . '.example.com/sso',
            'idp_x509_cert' => KeyPair::create()[0],
        ];
    }

    /**
     * Post the form to the controller.
     *
     * @param array<string,mixed> $data
     * @param bool $continue
     */
    private function post(array $data, bool $continue = false): void
    {
        $data += ['current_password' => Bootstrap::ADMIN_PASSWORD];
        $this->getRequest()->setMethod(Http::METHOD_POST)->setPostValue($data);
        if ($continue) {
            $this->getRequest()->setParam('back', 'edit');
        }

        $this->dispatch($this->uri);
    }

    #[
        DataFixture(UserFixture::class, ['username' => 'own', 'email' => self::SSO_EMAIL, 'role_id' => 1], 'admin'),
        DataFixture(Provider::class, ['code' => 'okta'], 'provider'),
        DataFixture(Domain::class, ['provider_id' => '$provider.provider_id$', 'domain' => self::SSO_DOMAIN]),
    ]
    public function testSaveRefusesTheProviderOfTheDomainOfTheAdmin(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');
        $this->loginAsManagedAdmin();

        $this->post(['provider_id' => $provider->getProviderId(), 'name' => 'Renamed'] + $this->formOf('okta'));

        $this->assertRedirect($this->stringContains('provider_id/' . $provider->getProviderId()));
        $this->assertSessionMessages(
            $this->equalTo([
                'You cannot change the &quot;Okta&quot; identity provider because it controls your own SSO login. '
                . 'Ask another admin user to change it.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $this->assertSame(
            'Okta',
            $this->_objectManager->create(ProviderRepositoryInterface::class)
                ->getById((int)$provider->getProviderId())
                ->getName()
        );
    }

    #[DataFixture(Provider::class, ['code' => 'okta'], 'provider')]
    public function testSaveRefusesTheProviderOfTheSsoLogin(): void
    {
        $provider = DataFixtureStorageManager::getStorage()->get('provider');
        $this->_objectManager->get(SsoSession::class)->start((int)$provider->getProviderId(), false);

        $this->post(['provider_id' => $provider->getProviderId(), 'is_active' => '0'] + $this->formOf('okta'));

        $this->assertSessionMessages(
            $this->equalTo([
                'You cannot change the &quot;Okta&quot; identity provider because it controls your own SSO login. '
                . 'Ask another admin user to change it.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $this->assertTrue(
            $this->_objectManager->create(ProviderRepositoryInterface::class)
                ->getById((int)$provider->getProviderId())
                ->isActive()
        );
    }
}
